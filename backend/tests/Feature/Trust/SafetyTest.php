<?php

namespace Tests\Feature\Trust;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Providers\Models\ProviderProfile;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use App\Domain\Trust\Models\SafetyReport;
use App\Domain\Trust\Services\SafetyService;
use App\Support\Api\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-095 acceptance (TRUST5-05, FR-ID-07, QA-04): report from listings/accounts, staff queue, block stops contact. */
class SafetyTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    private User $employer;

    private User $worker;

    private string $vacancy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->setModule('employment', true, true);
        $this->setModule('safety', true, true);
        $this->employer = $this->withRole('+94700002001', 'EMPLOYER');
        $this->worker = $this->withRole('+94700002002', 'WORKER');
        $this->vacancy = $this->postJson('/api/v1/me/vacancies', [
            'title' => 'Steel fabricator (welder)', 'duties' => 'Fabricate and weld structural steel for warehouse projects in our yard.',
            'skills' => ['H.01'], 'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time',
            'pay_basis' => 'negotiable',
        ], $this->h($this->employer))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/vacancies/{$this->vacancy}/publish", ['no_application_fee' => true], $this->h($this->employer))->assertOk();
        $this->putJson('/api/v1/me/worker-profile', ['headline' => 'Welder with 6 years of experience'], $this->h($this->worker))->assertOk();
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function withRole(string $phone, string $role): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => $role], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', $role)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);

        return $u;
    }

    private function moderator(): void
    {
        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
    }

    public function test_report_rules_staff_queue_and_reporter_privacy(): void
    {
        $w = $this->worker;
        $body = ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'fee_request', 'details' => 'They asked me for LKR 5,000 to get an interview.'];

        $this->postJson('/api/v1/reports', $body, $this->h($w))->assertStatus(400);   // Idempotency-Key required
        $this->postJson('/api/v1/reports', ['target_type' => 'nonsense'] + $body, $this->h($w, true))->assertStatus(422);
        $this->postJson('/api/v1/reports', ['target_id' => '00000000-0000-4000-8000-000000000000'] + $body, $this->h($w, true))->assertNotFound();
        $this->postJson('/api/v1/reports', ['details' => '<script>x</script>'] + $body, $this->h($w, true))->assertStatus(422);
        $this->postJson('/api/v1/reports', $body, $this->h($this->employer, true))->assertStatus(409)->assertJsonPath('error.code', 'safety.own_content');

        $r = $this->postJson('/api/v1/reports', $body, $this->h($w, true))->assertCreated()->assertJsonPath('status', 'received')->json();
        $this->postJson('/api/v1/reports', $body, $this->h($w, true))->assertStatus(409)->assertJsonPath('error.code', 'safety.already_reported');
        $row = SafetyReport::query()->sole();
        $this->assertTrue($row->urgent);
        $this->assertSame($this->employer->personalActor->id, $row->target_actor_id);
        // The reported employer hears nothing.
        $this->assertDatabaseMissing('notifications', ['actor_id' => $this->employer->personalActor->id, 'kind' => 'report_update']);
        $this->getJson('/api/v1/me/reports', $this->h($this->employer))->assertJsonCount(0, 'data');

        // Reporting an account works too, also while the reporter is suspended.
        Actor::query()->whereKey($w->personalActor->id)->update(['status' => Actor::STATUS_SUSPENDED]);
        $this->postJson('/api/v1/reports', ['target_type' => 'actor', 'target_id' => $this->employer->personalActor->id, 'reason' => 'abusive'], $this->h($w, true))
            ->assertCreated();
        Actor::query()->whereKey($w->personalActor->id)->update(['status' => Actor::STATUS_ACTIVE]);
        $this->postJson('/api/v1/reports', ['target_type' => 'actor', 'target_id' => $w->personalActor->id, 'reason' => 'spam'], $this->h($w, true))->assertStatus(409);

        // Staff queue: urgent first; reviewing and closing need moderation + a note.
        $this->moderator();
        $this->get(self::ADMIN.'/reports')->assertOk()->assertSee($r['number'])->assertSee('Steel fabricator (welder)')->assertSee('They asked me for LKR 5,000');
        $this->post(self::ADMIN."/reports/{$r['id']}/take")->assertSessionHas('status');
        $this->post(self::ADMIN."/reports/{$r['id']}/resolve", ['outcome' => 'actioned', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(self::ADMIN."/reports/{$r['id']}/resolve", ['outcome' => 'actioned', 'note' => 'Vacancy paused; employer warned.'])->assertSessionHas('status');
        $this->post(self::ADMIN."/reports/{$r['id']}/resolve", ['outcome' => 'dismissed', 'note' => 'again'])->assertSessionHasErrors('action');
        $this->assertSame('actioned', $row->fresh()->status);
        $this->assertDatabaseHas('notifications', ['actor_id' => $w->personalActor->id, 'kind' => 'report_update']);
        $mine = $this->getJson('/api/v1/me/reports', $this->h($w))->assertOk()->json('data');
        $this->assertSame('reviewed', collect($mine)->firstWhere('id', $r['id'])['status']);
        $this->assertStringNotContainsString('employer warned', json_encode($mine));
        $this->get(self::ADMIN.'/reports?status=actioned')->assertOk()->assertSee('Vacancy paused; employer warned.');

        // A new report is possible once the first is closed.
        $this->postJson('/api/v1/reports', $body, $this->h($w, true))->assertCreated();

        // Module switch.
        $this->setModule('safety', false, false);
        $this->postJson('/api/v1/reports', ['reason' => 'spam'] + $body, $this->h($w, true))->assertForbidden()->assertJsonPath('error.code', 'feature.disabled');
    }

    public function test_daily_report_limit(): void
    {
        $this->publishConfig(['safety.max_reports_per_day' => 1]);
        $this->postJson('/api/v1/reports', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'spam'], $this->h($this->worker, true))->assertCreated();
        $this->postJson('/api/v1/reports', ['target_type' => 'actor', 'target_id' => $this->employer->personalActor->id, 'reason' => 'spam'], $this->h($this->worker, true))
            ->assertStatus(429)->assertJsonPath('error.code', 'safety.too_many');
    }

    public function test_block_stops_new_contact_and_messages_both_ways(): void
    {
        $w = $this->worker;
        $e = $this->employer;
        $a = $this->postJson("/api/v1/vacancies/{$this->vacancy}/apply", [], $this->h($w, true))->assertCreated()->json('id');
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Hello'], $this->h($w))->assertCreated();

        $this->putJson("/api/v1/me/blocks/{$w->personalActor->id}", [], $this->h($w))->assertStatus(409)->assertJsonPath('error.code', 'safety.self');
        $this->putJson('/api/v1/me/blocks/00000000-0000-4000-8000-000000000000', [], $this->h($w))->assertNotFound();
        $this->putJson("/api/v1/me/blocks/{$e->personalActor->id}", [], $this->h($w))->assertOk();
        $this->putJson("/api/v1/me/blocks/{$e->personalActor->id}", [], $this->h($w))->assertOk();   // repeat is harmless
        $this->getJson('/api/v1/me/blocks', $this->h($w))->assertJsonCount(1, 'data')->assertJsonPath('data.0.actor_id', $e->personalActor->id);

        // Neither side can message; the error does not say who blocked whom.
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Hello again'], $this->h($w))->assertForbidden()->assertJsonPath('error.code', 'safety.blocked');
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Reply'], $this->h($e))->assertForbidden()->assertJsonPath('error.code', 'safety.blocked');
        // Status actions on existing work survive (the worker can still withdraw).
        $this->postJson("/api/v1/job-applications/{$a}/withdraw", [], $this->h($w))->assertOk();

        // New contact is refused too (a second vacancy by the same employer).
        $v2 = $this->postJson('/api/v1/me/vacancies', ['title' => 'Steel fitter (night shift)', 'duties' => 'Fit and erect steel frames for factory extensions in Ja-Ela.',
            'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'night', 'employment_type' => 'contract', 'pay_basis' => 'negotiable'], $this->h($e))->json('id');
        $this->postJson("/api/v1/me/vacancies/{$v2}/publish", ['no_application_fee' => true], $this->h($e))->assertOk();
        $this->postJson("/api/v1/vacancies/{$v2}/apply", [], $this->h($w, true))->assertForbidden()->assertJsonPath('error.code', 'safety.blocked');

        // Other people are unaffected by someone else's block.
        $other = $this->withRole('+94700002003', 'WORKER');
        $this->putJson('/api/v1/me/worker-profile', ['headline' => 'Fitter'], $this->h($other))->assertOk();
        $this->postJson("/api/v1/vacancies/{$v2}/apply", [], $this->h($other, true))->assertCreated();

        // Unblock restores contact. Unblocking works even while the module is off.
        $this->setModule('safety', false, false);
        $this->deleteJson("/api/v1/me/blocks/{$e->personalActor->id}", [], $this->h($w))->assertNoContent();
        $this->postJson("/api/v1/vacancies/{$v2}/apply", [], $this->h($w, true))->assertCreated();
    }

    public function test_guard_covers_every_messaging_module(): void
    {
        $a = $this->worker->personalActor->id;
        $b = $this->employer->personalActor->id;
        SafetyService::guard($a, $b);   // no block yet
        app(SafetyService::class)->block($this->employer, $this->employer->personalActor, $a);
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            try {
                SafetyService::guard($x, $y);
                $this->fail('expected a block');
            } catch (DomainException $e) {
                $this->assertSame('safety.blocked', $e->errorCode);
            }
        }
        // Every module that sends messages or starts contact checks blocks (review guard: a new module must add it).
        $this->assertSame(array_keys(SafetyService::CONVERSATIONS), ['quote', 'rental_booking', 'material_order', 'material_quote', 'labour_offer', 'property_inquiry', 'job_application']);
        foreach (['Jobs/Services/RequestService.php' => 2, 'Rentals/Services/RentalService.php' => 2, 'Property/Services/PropertyService.php' => 2,
            'Labour/Services/LabourService.php' => 2, 'Materials/Services/MaterialService.php' => 2, 'Materials/Services/RfqService.php' => 3, 'Employment/Services/EmploymentService.php' => 2] as $file => $n) {
            $this->assertSame($n, substr_count((string) file_get_contents(app_path('Domain/'.$file)), 'SafetyService::guard('), $file);
        }
    }

    public function test_conversation_report_with_consented_messages_and_block_without_account_id(): void
    {
        $w = $this->worker;
        $e = $this->employer;
        $a = $this->postJson("/api/v1/vacancies/{$this->vacancy}/apply", [], $this->h($w, true))->assertCreated()->json('id');
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Hello, is the job still open?'], $this->h($w))->assertCreated();
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Yes. Pay LKR 5,000 registration first.'], $this->h($e))->assertCreated();
        $conv = ['target_type' => 'conversation', 'target_id' => $a, 'conversation_kind' => 'job_application'];

        // Kind is required; strangers get 404 (no existence oracle).
        $this->postJson('/api/v1/reports', ['target_type' => 'conversation', 'target_id' => $a, 'reason' => 'scam'], $this->h($w, true))->assertStatus(422);
        $stranger = $this->withRole('+94700002009', 'WORKER');
        $this->postJson('/api/v1/reports', $conv + ['reason' => 'scam'], $this->h($stranger, true))->assertNotFound();
        $this->postJson('/api/v1/me/blocks', $conv, $this->h($stranger))->assertNotFound();

        $r = $this->postJson('/api/v1/reports', $conv + ['reason' => 'fee_request', 'include_messages' => true], $this->h($w, true))
            ->assertCreated()->assertJsonPath('messages_attached', true)->json();
        $row = SafetyReport::query()->findOrFail($r['id']);
        $this->assertSame($e->personalActor->id, $row->target_actor_id);
        $this->assertSame('job_application:'.$a, $row->context);
        $this->assertSame(['reporter', 'other'], array_column($row->evidence, 'from'));
        $this->assertStringNotContainsString($e->personalActor->id, json_encode($row->evidence));
        // Without consent nothing is copied.
        $plain = $this->postJson('/api/v1/reports', $conv + ['reason' => 'abusive'], $this->h($e, true))->assertCreated()->assertJsonPath('messages_attached', false)->json('id');
        $this->assertNull(SafetyReport::query()->findOrFail($plain)->evidence);

        // Staff see the consented messages only on that report.
        $this->moderator();
        $this->get(self::ADMIN.'/reports')->assertOk()->assertSee('Pay LKR 5,000 registration first.')->assertSee('Job application conversation');

        // Block the other side from inside the conversation.
        $this->postJson('/api/v1/me/blocks', $conv, $this->h($w))->assertOk()->assertJsonPath('actor_id', $e->personalActor->id);
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Hi'], $this->h($e))->assertForbidden()->assertJsonPath('error.code', 'safety.blocked');
        // Listing owners can also be blocked by listing id; own listing cannot.
        $this->postJson('/api/v1/me/blocks', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy], $this->h($e))->assertStatus(409)->assertJsonPath('error.code', 'safety.self');
    }

    public function test_provider_profile_can_be_reported(): void
    {
        $profile = ProviderProfile::query()->forceCreate(['actor_id' => $this->employer->personalActor->id, 'public_name' => 'Perera Engineering']);
        $this->postJson('/api/v1/reports', ['target_type' => 'provider_profile', 'target_id' => $profile->id, 'reason' => 'fake'], $this->h($this->worker, true))->assertCreated();
        $this->assertSame($this->employer->personalActor->id, SafetyReport::query()->sole()->target_actor_id);
        $this->postJson('/api/v1/reports', ['target_type' => 'provider_profile', 'target_id' => $profile->id, 'reason' => 'fake'], $this->h($this->employer, true))->assertStatus(409);
        $this->moderator();
        $this->get(self::ADMIN.'/reports')->assertOk()->assertSee('Perera Engineering');
    }
}
