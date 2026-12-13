<?php

namespace Tests\Feature\Employment;

use App\Domain\Catalog\Models\Category;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Employment\Services\EmploymentService;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-094 acceptance (WORK5-01/02/04): vacancies, worker profiles, consented sharing, application timeline, moderation. */
class EmploymentTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        $this->setModule('employment', true, true);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function withRole(string $phone, string $role, bool $active = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => $role], $this->h($u, true))->assertSuccessful();
        if ($active) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', $role)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    private function vacancy(User $e, array $over = []): string
    {
        return $this->postJson('/api/v1/me/vacancies', $over + [
            'title' => 'Steel fabricator (welder)', 'duties' => 'Fabricate and weld structural steel for warehouse projects in our Ja-Ela yard.',
            'skills' => ['H.01'], 'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time',
            'pay_basis' => 'month', 'pay_min' => '85000', 'pay_max' => '110000', 'safety' => 'PPE provided.',
        ], $this->h($e))->assertCreated()->json('id');
    }

    private function profile(User $w, array $over = []): void
    {
        $this->putJson('/api/v1/me/worker-profile', $over + ['headline' => 'Welder with 6 years of experience', 'skills' => ['H.01'], 'experience_years' => 6,
            'qualifications' => 'NVQ Level 4 welding', 'languages' => ['si', 'en'], 'districts' => ['LK-12'], 'about' => 'Reliable and careful.'], $this->h($w))->assertOk();
    }

    public function test_full_flow(): void
    {
        $pending = $this->withRole('+94700001011', 'EMPLOYER', false);
        $e = $this->withRole('+94700001012', 'EMPLOYER');
        $w = $this->withRole('+94700001013', 'WORKER');
        $w2 = $this->withRole('+94700001014', 'WORKER');
        $far = $this->withRole('+94700001015', 'WORKER');
        $x = $this->person('+94700001016');
        $this->profile($w);
        $this->profile($far, ['districts' => ['LK-31']]);

        // Validation and roles.
        $this->postJson('/api/v1/me/vacancies', ['title' => 'Steel fabricator', 'duties' => str_repeat('Weld steel. ', 3), 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time', 'pay_basis' => 'month'], $this->h($e))
            ->assertStatus(422)->assertJsonPath('error.code', 'employment.pay_required');
        $this->postJson('/api/v1/me/vacancies', ['title' => 'Steel fabricator', 'duties' => str_repeat('Weld steel. ', 3), 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time', 'pay_basis' => 'month', 'pay_min' => '90000', 'pay_max' => '80000'], $this->h($e))
            ->assertStatus(422)->assertJsonPath('error.code', 'employment.pay_range');
        $draft = $this->vacancy($pending);
        $this->postJson("/api/v1/me/vacancies/{$draft}/publish", ['no_application_fee' => true], $this->h($pending))->assertForbidden()->assertJsonPath('error.code', 'employment.not_verified');

        $v = $this->vacancy($e);
        $this->getJson("/api/v1/vacancies/{$v}")->assertNotFound();
        $this->postJson("/api/v1/me/vacancies/{$v}/publish", [], $this->h($e))->assertStatus(422)->assertJsonPath('error.code', 'employment.no_fee_required');
        $this->postJson("/api/v1/me/vacancies/{$v}/publish", ['no_application_fee' => true], $this->h($e))->assertOk()->assertJsonPath('status', 'published');
        // Matching workers are told (district + skill); the far-away worker is not.
        $this->assertDatabaseHas('notifications', ['actor_id' => $w->personalActor->id, 'kind' => 'job_match']);
        $this->assertDatabaseMissing('notifications', ['actor_id' => $far->personalActor->id, 'kind' => 'job_match']);

        // Public board in three languages; no phone, NIC or exact workplace.
        foreach (['en', 'si', 'ta'] as $l) {
            $res = $this->getJson('/api/v1/vacancies?district=LK-12&skill=H.01', ['Accept-Language' => $l])->assertOk()->assertJsonPath('data.0.id', $v)
                ->assertJsonPath('data.0.no_application_fee', true)->assertJsonMissingPath('data.0.status');
            $this->assertStringNotContainsString('+94700001012', (string) $res->getContent());
        }
        $this->getJson('/api/v1/vacancies?employment_type=part_time')->assertJsonCount(0, 'data');

        // Apply: worker chooses what to share; only those fields are copied.
        $this->postJson("/api/v1/vacancies/{$v}/apply", ['share' => ['skills']], $this->h($x, true))->assertForbidden()->assertJsonPath('error.code', 'employment.not_worker');
        $this->postJson("/api/v1/vacancies/{$v}/apply", ['share' => ['skills']], $this->h($w2, true))->assertStatus(409)->assertJsonPath('error.code', 'employment.profile_required');
        $a = $this->postJson("/api/v1/vacancies/{$v}/apply", ['share' => ['skills', 'experience_years'], 'note' => 'Available from next week.'], $this->h($w, true))
            ->assertCreated()->assertJsonPath('status', 'submitted')->assertJsonPath('shared.experience_years', 6)->assertJsonMissingPath('shared.qualifications')
            ->assertJsonMissingPath('shared.about')->json('id');
        $this->postJson("/api/v1/vacancies/{$v}/apply", ['share' => []], $this->h($w, true))->assertStatus(409)->assertJsonPath('error.code', 'employment.already_applied');
        $this->assertDatabaseHas('notifications', ['actor_id' => $e->personalActor->id, 'kind' => 'job_application']);

        // Only the two sides see it; opening it as the employer marks it viewed.
        $this->getJson("/api/v1/job-applications/{$a}", $this->h($x))->assertNotFound();
        $this->getJson("/api/v1/job-applications/{$a}", $this->h($pending))->assertNotFound();
        $this->getJson("/api/v1/me/vacancies/{$v}/applications", $this->h($pending))->assertNotFound();
        $this->getJson("/api/v1/job-applications/{$a}", $this->h($e))->assertOk()->assertJsonPath('status', 'viewed')->assertJsonMissingPath('shared.qualifications');

        // Timeline: shortlist → interview (message required) → offer → accept.
        $this->postJson("/api/v1/job-applications/{$a}/offer", ['note' => 'Offer'], $this->h($e))->assertStatus(409);
        $this->postJson("/api/v1/job-applications/{$a}/accept", [], $this->h($w))->assertStatus(409);
        $this->postJson("/api/v1/job-applications/{$a}/shortlist", [], $this->h($w))->assertForbidden();
        $this->postJson("/api/v1/job-applications/{$a}/shortlist", [], $this->h($e))->assertOk()->assertJsonPath('status', 'shortlisted');
        $this->postJson("/api/v1/job-applications/{$a}/interview", [], $this->h($e))->assertStatus(422)->assertJsonPath('error.code', 'employment.note_required');
        $this->postJson("/api/v1/job-applications/{$a}/interview", ['note' => 'Interview on 5 March at 10.00 at our yard office.'], $this->h($e))->assertOk();
        $this->getJson("/api/v1/job-applications/{$a}/messages", $this->h($w))->assertJsonPath('data.0.body', 'Interview on 5 March at 10.00 at our yard office.');
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'I will be there.'], $this->h($w))->assertCreated();
        $this->postJson("/api/v1/job-applications/{$a}/offer", ['note' => 'LKR 100,000 a month, start 15 March.'], $this->h($e))->assertOk()->assertJsonPath('status', 'offer');
        $res = $this->postJson("/api/v1/job-applications/{$a}/accept", [], $this->h($w))->assertOk()->assertJsonPath('status', 'accepted');
        $this->assertSame(['submitted', 'viewed', 'shortlisted', 'interview', 'offer', 'accepted'], array_column($res->json('timeline'), 'status'));
        $this->postJson("/api/v1/job-applications/{$a}/withdraw", [], $this->h($w))->assertStatus(409);
        $this->getJson('/api/v1/me/job-applications', $this->h($w))->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/me/vacancies', $this->h($e))->assertJsonPath('data.0.applications.accepted', 1);

        // Staff pause a misleading vacancy; the employer cannot resume it; staff release.
        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        $this->get(self::ADMIN.'/employment')->assertOk()->assertSee('Steel fabricator (welder)')->assertDontSee('Available from next week.');
        $this->post(self::ADMIN."/employment/{$v}/moderate", ['note' => 'Pay range looks misleading'])->assertSessionHas('status');
        $this->getJson("/api/v1/vacancies/{$v}")->assertNotFound();
        $this->postJson("/api/v1/me/vacancies/{$v}/resume", [], $this->h($e))->assertStatus(409);
        $this->putJson("/api/v1/me/vacancies/{$v}", ['title' => 'Steel fabricator (welder)', 'duties' => str_repeat('Weld steel. ', 3), 'district' => 'LK-12', 'town' => 'Ja-Ela',
            'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time', 'pay_basis' => 'negotiable'], $this->h($e))->assertStatus(409);
        $this->post(self::ADMIN."/employment/{$v}/moderate", ['note' => ''])->assertSessionHas('status');
        $this->getJson("/api/v1/vacancies/{$v}")->assertOk();

        // Expiry and the module switch.
        $this->travelTo(Carbon::parse('2027-04-01 09:00', 'Asia/Colombo'));
        $this->artisan('ironworks:requests-expire')->expectsOutputToContain('Vacancies expired: 1')->assertSuccessful();
        $this->getJson("/api/v1/vacancies/{$v}")->assertNotFound();
        $this->setModule('employment', false, false);
        $this->getJson('/api/v1/vacancies')->assertStatus(403);
        $this->putJson('/api/v1/me/worker-profile', ['headline' => 'x y z'], $this->h($w))->assertStatus(403);
    }

    public function test_worker_withdraws_and_declines_offer(): void
    {
        $e = $this->withRole('+94700001021', 'EMPLOYER');
        $w = $this->withRole('+94700001022', 'WORKER');
        $this->profile($w);
        $v = $this->vacancy($e, ['pay_basis' => 'negotiable', 'pay_min' => null, 'pay_max' => null]);
        $this->postJson("/api/v1/me/vacancies/{$v}/publish", ['no_application_fee' => true], $this->h($e))->assertOk();
        $this->postJson("/api/v1/vacancies/{$v}/apply", ['share' => ['skills']], $this->h($e, true))->assertStatus(403);   // employer has no WORKER role

        $a = $this->postJson("/api/v1/vacancies/{$v}/apply", [], $this->h($w, true))->assertCreated()->assertJsonPath('shared', ['headline' => 'Welder with 6 years of experience'])->json('id');
        $this->postJson("/api/v1/job-applications/{$a}/shortlist", [], $this->h($e))->assertOk();
        $this->postJson("/api/v1/job-applications/{$a}/offer", ['note' => 'Day rate negotiable'], $this->h($e))->assertOk();
        $this->postJson("/api/v1/job-applications/{$a}/decline", [], $this->h($w))->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->postJson("/api/v1/job-applications/{$a}/messages", ['body' => 'Hello'], $this->h($e))->assertStatus(409);
        $this->assertSame('withdrawn', JobApplication::query()->find($a)->status);
        $this->assertSame(0, app(EmploymentService::class)->expire());
        $this->postJson("/api/v1/me/vacancies/{$v}/close", [], $this->h($e))->assertOk()->assertJsonPath('status', 'closed');
        $this->assertSame('closed', JobVacancy::query()->find($v)->status);
    }
}
