<?php

namespace Tests\Feature\Labour;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourCheckLocation;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-100 acceptance (FR-LAB-02/03/05/08): worker and request details, offline entries, consented check-in location, weekly/monthly timesheet. */
class LabourPart3Test extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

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

    private function provider(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'LABOUR_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);

        return $u;
    }

    private function worker(User $p, string $name, array $over = []): string
    {
        return $this->postJson('/api/v1/me/labour-workers', $over + ['name' => $name, 'skills' => ['H.01'], 'experience_years' => 6, 'district' => 'LK-12',
            'day_rate' => '4500', 'overtime_rate' => '700'], $this->h($p))->assertCreated()->json('id');
    }

    private function request(User $c, array $over = []): string
    {
        return $this->postJson('/api/v1/labour-requests', $over + [
            'title' => 'Welders for warehouse roof', 'description' => 'Need welders for truss fabrication on site in Ja-Ela.',
            'positions' => [['skill' => 'H.01', 'quantity' => 1]], 'district' => 'LK-12', 'area' => 'Ja-Ela',
            'start_date' => '2027-03-01', 'end_date' => '2027-03-03', 'hours' => '8.00–17.00',
        ], $this->h($c, true))->assertCreated()->json('id');
    }

    /** Provider offers one worker, customer accepts; returns the assignment id. */
    private function hired(User $p, User $c, string $r, string $w, string $rate = '4500'): string
    {
        $o = $this->putJson("/api/v1/labour-requests/{$r}/offer", ['workers' => [['worker_id' => $w, 'skill' => 'H.01', 'day_rate' => $rate]], 'valid_until' => '2027-03-01'],
            $this->h($p))->assertOk()->json('id');
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($c, true))->assertOk();

        return LabourAssignment::query()->where('offer_id', $o)->sole()->id;
    }

    public function test_worker_and_request_details_with_availability(): void
    {
        $p = $this->provider('+94700005001');
        $c = $this->person('+94700005002');
        $this->postJson('/api/v1/me/labour-workers', ['name' => 'Bad', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500', 'shift' => 'evening'], $this->h($p))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation.failed')->assertJsonStructure(['error' => ['fields' => ['shift']]]);
        $this->postJson('/api/v1/me/labour-workers', ['name' => 'Bad', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500',
            'certificates' => [['name' => '<b>NVQ</b>']]], $this->h($p))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['certificates.0.name']]]);
        $this->postJson('/api/v1/me/labour-workers', ['name' => 'Bad', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500',
            'certificates' => array_fill(0, 11, ['name' => 'NVQ 3'])], $this->h($p))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['certificates']]]);
        $sunil = $this->worker($p, 'Sunil', ['certificates' => [['name' => 'NVQ Level 3 Welding', 'issuer' => 'TVEC', 'expires_on' => '2028-01-31'],
            ['name' => 'Working at height', 'expires_on' => '2026-12-31']], 'work_radius_km' => 40, 'shift' => 'day']);
        $later = $this->worker($p, 'Kamal', ['available_from' => '2027-03-02']);
        $mine = collect($this->getJson('/api/v1/me/labour-workers', $this->h($p))->json('data'))->keyBy('name');
        $this->assertSame(40, $mine['Sunil']['work_radius_km']);
        $this->assertSame('2027-03-02', $mine['Kamal']['available_from']);
        $this->assertSame('any', $mine['Kamal']['shift']);

        $this->postJson('/api/v1/labour-requests', ['title' => 'Night welders', 'description' => 'Night shift fabrication work.', 'positions' => [['skill' => 'H.01', 'quantity' => 1]],
            'district' => 'LK-12', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'hours' => '20.00–05.00', 'provides' => ['transport', 'drinks']], $this->h($c, true))
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['provides.1']]]);
        $plain = $this->request($c, ['start_date' => '2027-03-01']);
        $urgent = $this->request($c, ['title' => 'Urgent welders', 'start_date' => '2027-03-02', 'shift' => 'night', 'urgent' => true, 'long_term' => true,
            'qualifications' => 'NVQ Level 3 welding', 'provides' => ['meals', 'transport']]);
        $this->getJson("/api/v1/labour-requests/{$urgent}", $this->h($c))->assertOk()->assertJsonPath('shift', 'night')->assertJsonPath('urgent', true)
            ->assertJsonPath('long_term', true)->assertJsonPath('qualifications', 'NVQ Level 3 welding')->assertJsonPath('provides', ['transport', 'meals']);
        // Urgent requests come first in the provider feed, even with a later start.
        $this->assertSame([$urgent, $plain], collect($this->getJson('/api/v1/labour-feed', $this->h($p))->json('data'))->pluck('id')->all());

        // A worker free only after the first work day cannot be offered.
        $this->putJson("/api/v1/labour-requests/{$plain}/offer", ['workers' => [['worker_id' => $later, 'skill' => 'H.01', 'day_rate' => '4500']], 'valid_until' => '2027-03-01'],
            $this->h($p))->assertStatus(409)->assertJsonPath('error.code', 'labour.worker_unavailable');
        $this->putJson("/api/v1/labour-requests/{$urgent}/offer", ['workers' => [['worker_id' => $later, 'skill' => 'H.01', 'day_rate' => '4500']], 'valid_until' => '2027-03-01'],
            $this->h($p))->assertOk();
        $this->putJson("/api/v1/labour-requests/{$plain}/offer", ['workers' => [['worker_id' => $sunil, 'skill' => 'H.01', 'day_rate' => '4500']], 'valid_until' => '2027-03-01'],
            $this->h($p))->assertOk();
        // The customer sees the stated certificates, marked as not checked, with the expired one flagged; no radius or availability.
        $w = $this->getJson("/api/v1/labour-requests/{$plain}", $this->h($c))->json('offers.0.workers.0');
        $this->assertSame([['name' => 'NVQ Level 3 Welding', 'issuer' => 'TVEC', 'expires_on' => '2028-01-31', 'expired' => false, 'checked' => false],
            ['name' => 'Working at height', 'issuer' => null, 'expires_on' => '2026-12-31', 'expired' => true, 'checked' => false]], $w['certificates']);
        $this->assertArrayNotHasKey('work_radius_km', $w);
        $this->assertArrayNotHasKey('available_from', $w);
        // The database keeps the shapes even if the service is bypassed.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('labour_requests')->where('id', $plain)->update(['provides' => json_encode(['spa'])]));
    }

    public function test_offline_entry_and_consented_location_with_retention(): void
    {
        $p = $this->provider('+94700005011');
        $c = $this->person('+94700005012');
        $other = $this->provider('+94700005013');
        $as = $this->hired($p, $c, $this->request($c), $this->worker($p, 'Sunil'));
        $url = "/api/v1/labour-assignments/{$as}/attendance";
        $day = ['work_date' => '2027-03-01', 'status' => 'present', 'check_in' => '08:00'];
        $loc = ['lat' => 7.0612345, 'lng' => 79.8956789, 'accuracy_m' => 25, 'captured_at' => '2027-03-01T02:35:00Z'];   // 08:05 Colombo

        // Location only with consent, inside Sri Lanka, captured on the work day; device time within 7 days and not in the future.
        $this->postJson($url, $day + ['location' => $loc], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'labour.location_consent');
        $this->postJson($url, $day + ['location' => ['lat' => 51.5] + $loc, 'location_consent' => true], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'labour.location_outside');
        $this->postJson($url, $day + ['location' => ['captured_at' => '2027-02-28T10:00:00Z'] + $loc, 'location_consent' => true], $this->h($p))
            ->assertStatus(422)->assertJsonPath('error.code', 'labour.device_time');
        $this->postJson($url, $day + ['device_recorded_at' => '2027-03-01T05:00:00Z'], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'labour.device_time'); // 10:30 Colombo: future
        $this->postJson($url, $day + ['device_recorded_at' => '2027-02-28T18:00:00Z'], $this->h($p))->assertStatus(422)->assertJsonPath('error.code', 'labour.device_time'); // 23:30 the day before
        $this->postJson($url, $day + ['location' => $loc + ['street' => 'x'], 'location_consent' => true], $this->h($p))->assertStatus(422);
        $this->assertSame(0, LabourAttendance::query()->count());
        // Another provider cannot record on this assignment.
        $this->postJson($url, $day + ['location' => $loc, 'location_consent' => true], $this->h($other))->assertNotFound();

        $this->travelTo(Carbon::parse('2027-03-02 18:00', 'Asia/Colombo'));
        $this->postJson($url, $day + ['device_recorded_at' => '2027-03-01T03:00:00Z', 'location' => $loc, 'location_consent' => true], $this->h($p))->assertOk()
            ->assertJsonPath('recorded_offline', true)->assertJsonPath('device_recorded_at', '2027-03-01T03:00:00Z')->assertJsonPath('location_recorded', true)
            ->assertJsonPath('location.lat', '7.0612')->assertJsonPath('location.lng', '79.8957')->assertJsonPath('location.accuracy_m', 25);
        $this->assertSame(LabourCheckLocation::query()->sole()->consented_by_user_id, $p->id);
        $this->getJson("/api/v1/labour-requests/{$this->requestOf($as)}/work", $this->h($c))->assertOk()
            ->assertJsonPath('assignments.0.attendance.0.location.lat', '7.0612')->assertJsonPath('assignments.0.attendance.0.recorded_offline', true);

        // An edit without a location removes it; the history keeps that one was recorded.
        $this->postJson($url, $day + ['check_in' => '08:10'], $this->h($p))->assertOk()->assertJsonPath('location', null)->assertJsonPath('location_recorded', false)
            ->assertJsonPath('recorded_offline', false)->assertJsonPath('history.0.location_recorded', true)->assertJsonPath('history.0.recorded_offline', true);
        $this->assertSame(0, LabourCheckLocation::query()->count());

        // Retention: after the setting's days the point is deleted, the mark stays.
        $this->postJson($url, $day + ['location' => ['captured_at' => '2027-03-01T03:00:00Z'] + $loc, 'location_consent' => true], $this->h($p))->assertOk();
        $this->publishConfig(['labour.location_retention_days' => 10]);
        $this->travel(9)->days();
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame(1, LabourCheckLocation::query()->count());
        $this->travel(2)->days();
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame(0, LabourCheckLocation::query()->count());
        $this->getJson("/api/v1/labour-requests/{$this->requestOf($as)}/work", $this->h($c))->assertOk()
            ->assertJsonPath('assignments.0.attendance.0.location_recorded', true)->assertJsonPath('assignments.0.attendance.0.location', null);
    }

    private function requestOf(string $as): string
    {
        return LabourAssignment::query()->findOrFail($as)->request_id;
    }

    public function test_weekly_and_monthly_timesheet_add_up_to_the_worker_total(): void
    {
        $p = $this->provider('+94700005021');
        $c = $this->person('+94700005022');
        $r = $this->request($c, ['start_date' => '2027-03-01', 'end_date' => '2027-04-02']);
        $as = $this->hired($p, $c, $r, $this->worker($p, 'Sunil'), '4500.55');
        $this->travelTo(Carbon::parse('2027-04-02 18:00', 'Asia/Colombo'));
        $days = [['2027-03-01', 'present', '0'], ['2027-03-03', 'half_day', '0'], ['2027-03-08', 'half_day', '0'], ['2027-03-31', 'present', '2'], ['2027-04-01', 'half_day', '1.5']];
        foreach ($days as [$d, $st, $ot]) {
            $id = $this->postJson("/api/v1/labour-assignments/{$as}/attendance", ['work_date' => $d, 'status' => $st, 'overtime_hours' => $ot], $this->h($p))->assertOk()->json('id');
            $this->postJson("/api/v1/labour-attendance/{$id}/confirm", ['approve_overtime' => true], $this->h($c))->assertOk();
        }
        $sheet = $this->getJson("/api/v1/labour-requests/{$r}/work", $this->h($c))->assertOk()->json('timesheet');
        // 3.5 days × 4,500.55 = 15,751.925 → 15,751.93; overtime 3.5 h × 700 = 2,450.
        $this->assertSame('18201.93', $sheet['total']);
        $this->assertSame(['2027-03-01', '2027-03-08', '2027-03-29'], array_column($sheet['weeks'], 'period'));
        $this->assertSame(['1.5', '0.5', '1.5'], array_column($sheet['weeks'], 'days'));
        $this->assertSame(['0', '0', '3.5'], array_column($sheet['weeks'], 'overtime_hours'));
        $this->assertSame(['2027-03', '2027-04'], array_column($sheet['months'], 'period'));
        foreach (['weeks', 'months'] as $k) {
            $sum = array_sum(array_map(fn ($p) => Money::toCents($p['amount']), $sheet[$k]));
            $this->assertSame(Money::toCents($sheet['total']), $sum, "{$k} add up to the total");
        }
        // April = running total 18,201.93 − March (3 days 13,501.65 + 2 h 1,400 = 14,901.65).
        $this->assertSame(['14901.65', '3300.28'], array_column($sheet['months'], 'amount'));
    }
}
