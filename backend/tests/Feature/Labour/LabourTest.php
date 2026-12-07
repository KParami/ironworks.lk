<?php

namespace Tests\Feature\Labour;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourRequest;
use App\Domain\Labour\Services\LabourService;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-092 acceptance: workers, requests, offers, no double-booking of a worker, attendance with history, timesheets. */
class LabourTest extends TestCase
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

    public function test_workers_requests_and_privacy(): void
    {
        $pending = $this->provider('+94700000901', false);
        $p = $this->provider('+94700000902');
        $c = $this->person('+94700000903');
        $x = $this->person('+94700000904');

        $this->postJson('/api/v1/me/labour-workers', ['name' => 'Sunil', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500'], $this->h($x))
            ->assertForbidden()->assertJsonPath('error.code', 'labour.not_provider');
        $this->postJson('/api/v1/me/labour-workers', ['name' => 'Sunil', 'skills' => ['G.01'], 'district' => 'LK-12', 'day_rate' => '4500'], $this->h($p))
            ->assertStatus(422)->assertJsonPath('error.code', 'labour.invalid_skill');
        $this->postJson('/api/v1/me/labour-workers', ['name' => '<b>x</b>', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500'], $this->h($p))->assertStatus(422);
        $w1 = $this->worker($p, 'Sunil Perera');
        $this->worker($pending, 'Kamal');
        $this->putJson("/api/v1/me/labour-workers/{$w1}", ['name' => 'Sunil Perera', 'skills' => ['H.01', 'H.02'], 'district' => 'LK-12', 'day_rate' => '4800'], $this->h($x))->assertForbidden();
        $this->putJson("/api/v1/me/labour-workers/{$w1}", ['name' => 'Sunil Perera', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4800'], $this->h($pending))->assertNotFound();
        $this->putJson("/api/v1/me/labour-workers/{$w1}", ['name' => 'Sunil Perera', 'skills' => ['H.01', 'H.02'], 'district' => 'LK-12', 'day_rate' => '4800'], $this->h($p))
            ->assertOk()->assertJsonPath('day_rate', '4800.00');
        $this->getJson('/api/v1/me/labour-workers', $this->h($p))->assertOk()->assertJsonCount(1, 'data');

        // Request validation.
        $this->postJson('/api/v1/labour-requests', ['title' => 'Welders needed', 'description' => 'Ten characters at least.', 'positions' => [['skill' => 'H.01', 'quantity' => 1], ['skill' => 'H.01', 'quantity' => 1]],
            'district' => 'LK-12', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'hours' => '8-5'], $this->h($c, true))->assertStatus(422)->assertJsonPath('error.code', 'labour.duplicate_skill');
        $this->postJson('/api/v1/labour-requests', ['title' => 'Welders needed', 'description' => 'Ten characters at least.', 'positions' => [['skill' => 'H.01', 'quantity' => 1]],
            'district' => 'LK-12', 'start_date' => '2027-02-27', 'end_date' => '2027-03-02', 'hours' => '8-5'], $this->h($c, true))->assertStatus(422)->assertJsonPath('error.code', 'labour.invalid_dates');
        $this->postJson('/api/v1/labour-requests', ['title' => 'Welders needed', 'description' => 'Ten characters at least.', 'positions' => [['skill' => 'H.01', 'quantity' => 1]],
            'district' => 'LK-99', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'hours' => '8-5'], $this->h($c, true))->assertStatus(422)->assertJsonPath('error.code', 'labour.invalid_district');
        $r = $this->request($c);
        $this->assertDatabaseHas('notifications', ['actor_id' => $p->personalActor->id, 'kind' => 'labour_request']);

        // Requests are never public; the provider sees the request but not who posted it.
        $this->getJson("/api/v1/labour-requests/{$r}")->assertUnauthorized();
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($x))->assertNotFound();
        $feed = $this->getJson('/api/v1/labour-feed', $this->h($p))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $r);
        $this->assertStringNotContainsString('+94700000903', (string) $feed->getContent());
        $this->assertStringNotContainsString($c->personalActor->id, (string) $feed->getContent());
        $this->getJson('/api/v1/labour-feed', $this->h($x))->assertForbidden();
        $this->getJson("/api/v1/labour-requests/{$r}/as-provider", $this->h($p))->assertOk()->assertJsonPath('my_offer', null)->assertJsonMissingPath('offer_count');
        $this->getJson("/api/v1/labour-requests/{$r}/as-provider", $this->h($c))->assertForbidden();
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($c))->assertOk()->assertJsonPath('positions.0.quantity', 2)->assertJsonPath('offers', []);

        // Module switched off: new requests and offers are refused.
        $this->setModule('labour', false, false);
        $this->postJson('/api/v1/labour-requests', [], $this->h($c, true))->assertStatus(403);
        $this->getJson('/api/v1/labour-feed', $this->h($p))->assertStatus(403);
    }

    public function test_offers_accept_and_no_double_booking(): void
    {
        $pending = $this->provider('+94700000911', false);
        $p = $this->provider('+94700000912');
        $p2 = $this->provider('+94700000913');
        $c = $this->person('+94700000914');
        $c2 = $this->person('+94700000915');
        $w1 = $this->worker($p, 'Sunil');
        $w2 = $this->worker($p, 'Nimal', ['H.01', 'H.05'], '4000', null);
        $w3 = $this->worker($p, 'Ruwan', ['H.06']);
        $pw = $this->worker($pending, 'Kamal');
        $o2w = $this->worker($p2, 'Saman', ['H.01'], '5000');
        $r = $this->request($c);
        $r2 = $this->request($c2, ['start_date' => '2027-03-03', 'end_date' => '2027-03-05']);

        $this->offer($pending, $r, [['worker_id' => $pw, 'skill' => 'H.01', 'day_rate' => '4500']], status: 403);
        $this->offer($p, $r, [['worker_id' => $w3, 'skill' => 'H.06', 'day_rate' => '4500']], status: 422);       // skill not requested
        $this->offer($p, $r, [['worker_id' => $o2w, 'skill' => 'H.01', 'day_rate' => '4500']], status: 422);      // not my worker
        $this->offer($p, $r, [['worker_id' => $w1, 'skill' => 'H.05', 'day_rate' => '4500']], status: 422);       // worker lacks skill
        $this->offer($p, $r, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4500']], '2027-03-09', 422); // valid past the job
        $this->offer($c, $r, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4500']], status: 403);       // customer is not a provider

        $o = $this->offer($p, $r, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4500'], ['worker_id' => $w2, 'skill' => 'H.05', 'day_rate' => '4000.50']]);
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($c))->assertJsonPath('offers.0.day_total', '8500.50')->assertJsonPath('offers.0.total', '25501.50')
            ->assertJsonPath('offers.0.workers.0.experience_years', 6)->assertJsonMissingPath('offers.0.workers.0.district');
        $o2 = $this->offer($p2, $r, [['worker_id' => $o2w, 'skill' => 'H.01', 'day_rate' => '5000']]);
        // The same worker offered for an overlapping job elsewhere.
        $o3 = $this->offer($p, $r2, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4600']]);
        // A provider only sees its own offer; a stranger cannot accept.
        $this->getJson("/api/v1/labour-requests/{$r}/as-provider", $this->h($p2))->assertJsonPath('my_offer.id', $o2);
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c2, true))->assertNotFound();
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($p, true))->assertNotFound();

        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c, true))->assertOk()->assertJsonPath('status', 'accepted');
        $this->assertDatabaseHas('labour_offers', ['id' => $o2, 'status' => 'declined']);
        $this->assertDatabaseHas('labour_requests', ['id' => $r, 'status' => 'awarded']);
        $this->assertSame(2, LabourAssignment::query()->where('request_id', $r)->count());
        $this->postJson("/api/v1/labour-offers/{$o2}/accept", [], $this->h($c, true))->assertStatus(409);

        // Sunil is now committed 1–3 March: the overlapping offer cannot be accepted, nor can a new one name him.
        $this->postJson("/api/v1/labour-offers/{$o3}/accept", [], $this->h($c2, true))->assertStatus(409)->assertJsonPath('error.code', 'labour.worker_busy');
        $this->assertSame(0, LabourAssignment::query()->where('request_id', $r2)->count());
        $this->offer($p, $r2, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4600']], status: 409);
        // The database itself refuses an overlapping commitment.
        try {
            DB::transaction(fn () => DB::table('labour_assignments')->insert(['id' => (string) Str::uuid(), 'request_id' => $r2, 'offer_id' => $o3,
                'worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4600', 'start_date' => '2027-03-03', 'end_date' => '2027-03-05', 'created_at' => now(), 'updated_at' => now()]));
            $this->fail('overlap must be refused');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->errorInfo[0]);
        }

        // Withdraw and cancel.
        $this->postJson("/api/v1/labour-offers/{$o3}/withdraw", [], $this->h($p2))->assertNotFound();
        $this->postJson("/api/v1/labour-offers/{$o3}/withdraw", [], $this->h($p))->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->postJson("/api/v1/labour-requests/{$r2}/cancel", [], $this->h($c))->assertNotFound();
        $this->postJson("/api/v1/labour-requests/{$r2}/cancel", [], $this->h($c2))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson("/api/v1/labour-requests/{$r}/cancel", [], $this->h($c))->assertStatus(409);
        $this->getJson('/api/v1/me/labour-offers', $this->h($p))->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_attendance_history_lock_and_timesheet(): void
    {
        $p = $this->provider('+94700000921');
        $p2 = $this->provider('+94700000922');
        $c = $this->person('+94700000923');
        $w1 = $this->worker($p, 'Sunil', ['H.01'], '4500', '700');
        $w2 = $this->worker($p, 'Nimal', ['H.05'], '4000', null);
        $r = $this->request($c);
        $o = $this->offer($p, $r, [['worker_id' => $w1, 'skill' => 'H.01', 'day_rate' => '4500'], ['worker_id' => $w2, 'skill' => 'H.05', 'day_rate' => '4000']]);
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c, true))->assertOk();
        $work = $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p))->assertOk();
        $a1 = collect($work->json('assignments'))->firstWhere('worker', 'Sunil')['id'];
        $a2 = collect($work->json('assignments'))->firstWhere('worker', 'Nimal')['id'];
        $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($p2))->assertNotFound();

        // Day 1: future dates and other providers are refused.
        $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-02', 'status' => 'present'], $this->h($p))->assertStatus(422);
        $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-01', 'status' => 'present'], $this->h($p2))->assertNotFound();
        $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-01', 'status' => 'present'], $this->h($c))->assertForbidden();
        $d1 = $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-01', 'status' => 'late', 'check_in' => '08:40', 'check_out' => '17:00'], $this->h($p))
            ->assertOk()->assertJsonPath('revision', 1)->json('id');
        // Correction keeps the first version.
        $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'check_in' => '08:00', 'check_out' => '19:00',
            'overtime_hours' => '2', 'note' => 'Stayed for concrete pour'], $this->h($p))->assertOk()->assertJsonPath('revision', 2)->assertJsonPath('history.0.status', 'late')
            ->assertJsonPath('history.0.check_in', '08:40');
        $n1 = $this->postJson("/api/v1/labour-assignments/{$a2}/attendance", ['work_date' => '2027-03-01', 'status' => 'half_day'], $this->h($p))->assertOk()->json('id');

        // Only the customer reviews; a dispute needs a reason; confirmed days are locked.
        $this->postJson("/api/v1/labour-attendance/{$d1}/confirm", [], $this->h($p))->assertNotFound();
        $this->postJson("/api/v1/labour-attendance/{$n1}/dispute", [], $this->h($c))->assertStatus(422)->assertJsonPath('error.code', 'labour.reason_required');
        $this->postJson("/api/v1/labour-attendance/{$d1}/confirm", ['approve_overtime' => true], $this->h($c))->assertOk()->assertJsonPath('review', 'confirmed')
            ->assertJsonPath('overtime_approved', true);
        $this->postJson("/api/v1/labour-attendance/{$d1}/confirm", [], $this->h($c))->assertStatus(409)->assertJsonPath('error.code', 'labour.already_reviewed');
        $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-01', 'status' => 'absent'], $this->h($p))
            ->assertStatus(409)->assertJsonPath('error.code', 'labour.attendance_locked');
        $this->postJson("/api/v1/labour-attendance/{$n1}/dispute", ['note' => 'He left at 10am'], $this->h($c))->assertOk()->assertJsonPath('review', 'disputed');

        // Day 2.
        $this->travelTo(Carbon::parse('2027-03-02 18:00', 'Asia/Colombo'));
        $d2 = $this->postJson("/api/v1/labour-assignments/{$a1}/attendance", ['work_date' => '2027-03-02', 'status' => 'half_day', 'overtime_hours' => '1.5'], $this->h($p))->assertOk()->json('id');
        $this->postJson("/api/v1/labour-attendance/{$d2}/confirm", ['approve_overtime' => false], $this->h($c))->assertOk()->assertJsonPath('overtime_approved', false);
        $this->postJson("/api/v1/labour-assignments/{$a2}/attendance", ['work_date' => '2027-03-02', 'status' => 'present'], $this->h($p))->assertOk();

        // Timesheet: Sunil 1.5 confirmed days × 4500 + 2h × 700 = 8150; Nimal: one disputed, one pending → 0.
        $sheet = $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->assertOk()->json('timesheet');
        $sunil = collect($sheet['rows'])->firstWhere('worker', 'Sunil');
        $nimal = collect($sheet['rows'])->firstWhere('worker', 'Nimal');
        $this->assertSame(['1.5', '2', '8150.00'], [$sunil['days'], $sunil['overtime_hours'], $sunil['amount']]);
        $this->assertSame([1, 1, '0.00'], [$nimal['pending_days'], $nimal['disputed_days'], $nimal['amount']]);
        $this->assertSame('8150.00', $sheet['total']);

        // The provider corrects the disputed day; it returns to pending with history.
        $this->travelTo(Carbon::parse('2027-03-03 09:00', 'Asia/Colombo'));
        $this->postJson("/api/v1/labour-assignments/{$a2}/attendance", ['work_date' => '2027-03-01', 'status' => 'absent', 'note' => 'Agreed absent'], $this->h($p))
            ->assertOk()->assertJsonPath('review', 'pending')->assertJsonPath('history.0.review', 'disputed')->assertJsonPath('history.0.customer_note', 'He left at 10am');

        // Messages between the two sides only.
        $this->postJson("/api/v1/labour-offers/{$o}/messages", ['body' => 'Please bring welding screens.'], $this->h($c))->assertCreated();
        $this->getJson("/api/v1/labour-offers/{$o}/messages", $this->h($p))->assertOk()->assertJsonPath('data.0.mine', false);
        $this->getJson("/api/v1/labour-offers/{$o}/messages", $this->h($p2))->assertNotFound();
    }

    public function test_expiry_limits_and_staff_oversight(): void
    {
        $p = $this->provider('+94700000931');
        $c = $this->person('+94700000932');
        $this->worker($p, 'Sunil');
        $this->publishConfig(['labour.max_open_requests' => 1]);
        $r = $this->request($c, ['start_date' => '2027-03-20', 'end_date' => '2027-03-21']);
        $this->postJson('/api/v1/labour-requests', ['title' => 'Masons needed now', 'description' => 'Ten characters at least.', 'positions' => [['skill' => 'H.05', 'quantity' => 1]],
            'district' => 'LK-12', 'start_date' => '2027-03-05', 'end_date' => '2027-03-06', 'hours' => '8-5'], $this->h($c, true))->assertStatus(409)->assertJsonPath('error.code', 'labour.too_many_open');
        foreach (['en' => 'too many open labour requests', 'si' => 'කම්කරු ඉල්ලීම්', 'ta' => 'தொழிலாளர் கோரிக்கைகள்'] as $locale => $text) {
            $msg = $this->postJson('/api/v1/labour-requests', ['title' => 'Masons needed now', 'description' => 'Ten characters at least.', 'positions' => [['skill' => 'H.05', 'quantity' => 1]],
                'district' => 'LK-12', 'start_date' => '2027-03-05', 'end_date' => '2027-03-06', 'hours' => '8-5'], $this->h($c, true) + ['Accept-Language' => $locale])->json('error.message');
            $this->assertStringContainsString($text, $msg);
        }
        $this->assertSame('2027-03-15', LabourRequest::query()->find($r)->expires_at->setTimezone('Asia/Colombo')->toDateString()); // 14 days

        $mod = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $mod->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $mod->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now])
            ->get(self::ADMIN.'/labour')->assertOk()->assertSee('Welders for warehouse roof')->assertDontSee('+94700000932');
        $this->post(self::ADMIN."/labour/requests/{$r}/hide", ['hide' => 1, 'reason' => 'Contact details in text'])->assertSessionHas('status');
        $this->getJson('/api/v1/labour-feed', $this->h($p))->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/labour-requests/{$r}/as-provider", $this->h($p))->assertNotFound();
        $this->getJson("/api/v1/labour-requests/{$r}", $this->h($c))->assertJsonPath('hidden_reason', 'Contact details in text');
        $this->get(self::ADMIN.'/labour?tab=disputes')->assertOk();

        $this->travelTo(Carbon::parse('2027-03-16 09:00', 'Asia/Colombo'));
        $this->assertSame(1, app(LabourService::class)->expire());
        $this->assertDatabaseHas('labour_requests', ['id' => $r, 'status' => 'expired']);
        $this->artisan('ironworks:requests-expire')->expectsOutputToContain('Expired labour requests: 0')->assertSuccessful();
    }
}
