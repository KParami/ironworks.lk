<?php

namespace Tests\Feature\Labour;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourRequest;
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

/** IW-099 acceptance (FR-LAB-04/05/07): partial fulfilment, site code, replacement/extension/removal, safety incidents. */
class LabourPart2Test extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase, StaffTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        $this->setModule('labour', true, true);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function provider(string $phone, bool $verified = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->h($u, true))->assertSuccessful();
        if ($verified) {
            ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'LABOUR_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        }

        return $u;
    }

    private function worker(User $p, string $name, array $skills = ['H.01'], string $rate = '4500', ?string $ot = '700'): string
    {
        return $this->postJson('/api/v1/me/labour-workers', ['name' => $name, 'skills' => $skills, 'experience_years' => 6, 'district' => 'LK-12',
            'day_rate' => $rate, 'overtime_rate' => $ot], $this->h($p))->assertCreated()->json('id');
    }

    private function request(User $c, array $over = []): string
    {
        return $this->postJson('/api/v1/labour-requests', $over + [
            'title' => 'Welders for warehouse roof', 'description' => 'Need welders for truss fabrication on site in Ja-Ela.',
            'positions' => [['skill' => 'H.01', 'quantity' => 2], ['skill' => 'H.05', 'quantity' => 1]], 'district' => 'LK-12', 'area' => 'Ja-Ela',
            'start_date' => '2027-03-01', 'end_date' => '2027-03-03', 'hours' => '8.00–17.00', 'safety' => 'Helmets and boots provided.',
        ], $this->h($c, true))->assertCreated()->json('id');
    }

    private function offer(User $p, string $r, array $workers, string $valid = '2027-03-02', int $status = 200): ?string
    {
        $res = $this->putJson("/api/v1/labour-requests/{$r}/offer", ['workers' => $workers, 'valid_until' => $valid, 'terms' => 'Wages paid weekly.'], $this->h($p))->assertStatus($status);

        return $status === 200 ? $res->json('id') : null;
    }

    public function test_partial_fulfilment_until_every_skill_is_filled(): void
    {
        $p1 = $this->provider('+94700004001');
        $p2 = $this->provider('+94700004002');
        $c = $this->person('+94700004003');
        $a1 = $this->worker($p1, 'Sunil');
        $b1 = $this->worker($p2, 'Kamal');
        $b2 = $this->worker($p2, 'Nimal', ['H.05']);
        $b3 = $this->worker($p2, 'Ruwan');
        $r = $this->request($c);   // H.01 × 2, H.05 × 1

        $o1 = $this->offer($p1, $r, [['worker_id' => $a1, 'skill' => 'H.01', 'day_rate' => '5000']]);
        $o2 = $this->offer($p2, $r, [['worker_id' => $b1, 'skill' => 'H.01', 'day_rate' => '4800'], ['worker_id' => $b3, 'skill' => 'H.01', 'day_rate' => '4800'],
            ['worker_id' => $b2, 'skill' => 'H.05', 'day_rate' => '5200']]);

        // Accept the first offer and keep looking.
        $this->postJson("/api/v1/labour-offers/{$o1}/accept", ['keep_open' => true], $this->h($c, true))->assertOk()->assertJsonPath('status', 'accepted');
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($c))->assertJsonPath('status', 'open');
        $this->assertSame(['H.01' => 1, 'H.05' => 1], $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->json('remaining'));
        // The second offer now has one welder too many.
        $this->postJson("/api/v1/labour-offers/{$o2}/accept", ['keep_open' => true], $this->h($c, true))->assertStatus(409)->assertJsonPath('error.code', 'labour.over_filled');
        $this->offer($p2, $r, [['worker_id' => $b1, 'skill' => 'H.01', 'day_rate' => '4800'], ['worker_id' => $b3, 'skill' => 'H.01', 'day_rate' => '4800']], '2027-03-02', 422);
        $o2 = $this->offer($p2, $r, [['worker_id' => $b1, 'skill' => 'H.01', 'day_rate' => '4800'], ['worker_id' => $b2, 'skill' => 'H.05', 'day_rate' => '5200']]);
        // Cancelling is refused once workers are committed.
        $this->postJson("/api/v1/labour-requests/{$r}/cancel", [], $this->h($c))->assertStatus(409)->assertJsonPath('error.code', 'labour.has_accepted');
        // Filling the last places awards the request automatically.
        $this->postJson("/api/v1/labour-offers/{$o2}/accept", ['keep_open' => true], $this->h($c, true))->assertOk();
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($c))->assertJsonPath('status', 'awarded');
        $w = $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->assertOk()->assertJsonCount(3, 'assignments')->assertJsonCount(2, 'offers')->json();
        $this->assertSame(['H.01' => 0, 'H.05' => 0], $w['remaining']);
        // Each provider sees only its own workers.
        $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p1))->assertOk()->assertJsonCount(1, 'assignments')->assertJsonPath('remaining', null);
        $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p2))->assertOk()->assertJsonCount(2, 'assignments');
    }

    public function test_finish_hiring_and_expiry_keep_accepted_workers(): void
    {
        $p = $this->provider('+94700004011');
        $c = $this->person('+94700004012');
        $w = $this->worker($p, 'Sunil');
        $r = $this->request($c);
        $o = $this->offer($p, $r, [['worker_id' => $w, 'skill' => 'H.01', 'day_rate' => '5000']]);
        $this->postJson("/api/v1/labour-requests/{$r}/finish", [], $this->h($c))->assertStatus(409);
        $this->postJson("/api/v1/labour-offers/{$o}/accept", ['keep_open' => true], $this->h($c, true))->assertOk();
        $this->postJson("/api/v1/labour-requests/{$r}/finish", [], $this->h($c))->assertOk()->assertJsonPath('status', 'awarded');

        $r2 = $this->request($c, ['start_date' => '2027-03-10', 'end_date' => '2027-03-12']);
        $w2 = $this->worker($p, 'Kamal');
        $o2 = $this->offer($p, $r2, [['worker_id' => $w2, 'skill' => 'H.01', 'day_rate' => '5000']], '2027-03-09');
        $this->postJson("/api/v1/labour-offers/{$o2}/accept", ['keep_open' => true], $this->h($c, true))->assertOk();
        $this->travel(30)->days();
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame('awarded', LabourRequest::query()->find($r2)->status);
    }

    public function test_site_code_marks_attendance_and_locks_after_wrong_tries(): void
    {
        $p = $this->provider('+94700004021');
        $c = $this->person('+94700004022');
        $x = $this->person('+94700004023');
        $w = $this->worker($p, 'Sunil');
        $r = $this->request($c);
        $o = $this->offer($p, $r, [['worker_id' => $w, 'skill' => 'H.01', 'day_rate' => '5000']]);
        $this->postJson("/api/v1/labour-requests/{$r}/site-code", [], $this->h($c))->assertStatus(409);   // nothing committed yet
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c, true))->assertOk();
        $as = $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p))->json('assignments.0.id');

        $this->postJson("/api/v1/labour-requests/{$r}/site-code", [], $this->h($x))->assertNotFound();
        $this->postJson("/api/v1/labour-requests/{$r}/site-code", [], $this->h($p))->assertNotFound();
        $code = $this->postJson("/api/v1/labour-requests/{$r}/site-code", [], $this->h($c))->assertOk()->assertHeader('Cache-Control')->assertJsonPath('work_date', '2027-03-01')->json('code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertDatabaseMissing('labour_site_codes', ['code_hash' => $code]);   // only a keyed hash is stored

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'site_code' => $wrong], $this->h($p))
            ->assertStatus(422)->assertJsonPath('error.code', 'labour.site_code_wrong');
        $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'check_in' => '08:05', 'site_code' => $code], $this->h($p))
            ->assertOk()->assertJsonPath('site_code_verified', true);
        // An edit without the code is no longer marked as confirmed by code; the history keeps the earlier mark.
        $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => '2027-03-01', 'status' => 'late', 'check_in' => '08:40'], $this->h($p))
            ->assertOk()->assertJsonPath('site_code_verified', false)->assertJsonPath('history.0.site_code_verified', true);
        for ($i = 0; $i < 4; $i++) {   // one wrong try already counted above
            $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'site_code' => $wrong], $this->h($p))->assertStatus(422);
        }
        $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'site_code' => $code], $this->h($p))
            ->assertStatus(429)->assertJsonPath('error.code', 'labour.site_code_locked');
    }

    public function test_replacement_extension_removal_and_incidents(): void
    {
        $p = $this->provider('+94700004031');
        $c = $this->person('+94700004032');
        $x = $this->person('+94700004033');
        $w1 = $this->worker($p, 'Sunil');
        $w2 = $this->worker($p, 'Kamal');
        $w3 = $this->worker($p, 'Nimal', ['H.05']);
        $busy = $this->worker($p, 'Ruwan');
        $r = $this->request($c, ['positions' => [['skill' => 'H.01', 'quantity' => 2]], 'end_date' => '2027-03-05']);
        $o = $this->offer($p, $r, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '5000'], ['worker_id' => $busy, 'skill' => 'H.01', 'day_rate' => '5000']]);
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c, true))->assertOk();
        $assignments = collect($this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->json('assignments'));
        $as1 = $assignments->firstWhere('worker', 'Sunil')['id'];
        $as2 = $assignments->firstWhere('worker', 'Ruwan')['id'];
        $this->postJson("/api/v1/labour-assignments/{$as1}/attendance", ['work_date' => '2027-03-01', 'status' => 'present'], $this->h($p))->assertOk();

        // Replacement: provider proposes; worker must be eligible and free; only the customer approves.
        $this->postJson("/api/v1/labour-assignments/{$as1}/changes", ['kind' => 'replacement', 'new_worker_id' => $w3, 'from_date' => '2027-03-02', 'reason' => 'Sick'], $this->h($p))
            ->assertStatus(422)->assertJsonPath('error.code', 'labour.invalid_worker');   // wrong skill
        $this->postJson("/api/v1/labour-assignments/{$as1}/changes", ['kind' => 'replacement', 'new_worker_id' => $w2, 'from_date' => '2027-03-02', 'reason' => 'Sick'], $this->h($c))
            ->assertForbidden();
        $ch = $this->postJson("/api/v1/labour-assignments/{$as1}/changes", ['kind' => 'replacement', 'new_worker_id' => $w2, 'from_date' => '2027-03-02', 'reason' => 'Sunil is sick'], $this->h($p))
            ->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->postJson("/api/v1/labour-assignments/{$as1}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-08', 'reason' => 'More work'], $this->h($c))
            ->assertStatus(409)->assertJsonPath('error.code', 'labour.change_pending');
        $this->postJson("/api/v1/labour-changes/{$ch}/approve", [], $this->h($p))->assertForbidden();
        $this->postJson("/api/v1/labour-changes/{$ch}/approve", [], $this->h($x))->assertNotFound();
        $this->postJson("/api/v1/labour-changes/{$ch}/approve", [], $this->h($c))->assertOk()->assertJsonPath('status', 'approved');
        $work = collect($this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->json('assignments'));
        $this->assertSame('2027-03-01', $work->firstWhere('worker', 'Sunil')['end_date']);   // the recorded day stays
        $this->assertSame(['2027-03-02', '2027-03-05'], [$work->firstWhere('worker', 'Kamal')['start_date'], $work->firstWhere('worker', 'Kamal')['end_date']]);
        $this->assertSame(['H.01' => 0], $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->json('remaining'));
        $this->postJson("/api/v1/labour-changes/{$ch}/decline", ['note' => 'x'], $this->h($c))->assertStatus(409);

        // Extension: customer proposes, provider approves; the database still refuses double booking.
        $other = $this->request($c, ['title' => 'Second site needs welders', 'positions' => [['skill' => 'H.01', 'quantity' => 1]], 'start_date' => '2027-03-07', 'end_date' => '2027-03-09']);
        $o2 = $this->offer($p, $other, [['worker_id' => $w2, 'skill' => 'H.01', 'day_rate' => '5000']], '2027-03-06');
        $this->postJson("/api/v1/labour-offers/{$o2}/accept", [], $this->h($c, true))->assertOk();
        $asK = $work->firstWhere('worker', 'Kamal')['id'];
        $ext = $this->postJson("/api/v1/labour-assignments/{$asK}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-08', 'reason' => 'More work'], $this->h($c))->assertCreated()->json('id');
        $this->postJson("/api/v1/labour-changes/{$ext}/approve", [], $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'labour.worker_busy');
        $this->postJson("/api/v1/labour-changes/{$ext}/decline", [], $this->h($p))->assertStatus(422);
        $this->postJson("/api/v1/labour-changes/{$ext}/decline", ['note' => 'Booked elsewhere'], $this->h($p))->assertOk()->assertJsonPath('status', 'declined');
        $ext = $this->postJson("/api/v1/labour-assignments/{$asK}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-06', 'reason' => 'One more day'], $this->h($c))->assertCreated()->json('id');
        $this->postJson("/api/v1/labour-changes/{$ext}/approve", [], $this->h($p))->assertOk();
        $this->assertSame('2027-03-06', LabourAssignment::query()->find($asK)->end_date->toDateString());

        // Removal: customer only, with a reason, from today or later.
        $this->postJson("/api/v1/labour-assignments/{$as2}/remove", ['from_date' => '2027-03-03', 'reason' => 'No longer needed'], $this->h($p))->assertForbidden();
        $this->postJson("/api/v1/labour-assignments/{$as2}/remove", ['from_date' => '2027-02-28', 'reason' => 'No longer needed'], $this->h($c))->assertStatus(422);
        $this->postJson("/api/v1/labour-assignments/{$as2}/remove", ['from_date' => '2027-03-03', 'reason' => 'No longer needed'], $this->h($c))->assertCreated()
            ->assertJsonPath('kind', 'removal')->assertJsonPath('status', 'approved');
        $this->assertSame('2027-03-02', LabourAssignment::query()->find($as2)->end_date->toDateString());
        $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p))->assertJsonCount(4, 'changes');

        // Safety incidents: either side; staff see them.
        $this->postJson("/api/v1/labour-requests/{$r}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => 'Loose scaffold board fell near a worker.'], $this->h($x))
            ->assertNotFound();
        $this->postJson("/api/v1/labour-requests/{$r}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-09', 'description' => 'Loose scaffold board fell near a worker.'], $this->h($p))
            ->assertStatus(422);
        $this->postJson("/api/v1/labour-requests/{$r}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => 'Loose scaffold board fell near a worker.',
            'action_taken' => 'Scaffold re-tied; toolbox talk held.'], $this->h($p))->assertCreated()->assertJsonPath('side', 'provider');
        $this->assertDatabaseHas('notifications', ['actor_id' => $c->personalActor->id, 'kind' => 'labour_update']);
        $this->getJson("/api/v1/labour-requests/{$r}/incidents", $this->h($c))->assertOk()->assertJsonCount(1, 'data');
        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        $this->get(self::ADMIN.'/labour?tab=incidents')->assertOk()->assertSee('Loose scaffold board fell near a worker.');
    }
}
