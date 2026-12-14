<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourChange;
use App\Domain\Labour\Models\LabourIncident;
use App\Domain\Labour\Models\LabourOffer;
use App\Domain\Labour\Models\LabourWorker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051e: My business → Labour supply on the website — workers, requests and offers, the work page. */
class SiteBusinessLabourTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->setModule('labour', true, true);
        $this->provider = $this->labourProvider('+94700002501');
        $this->customer = $this->person('+94700002502');
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function labourProvider(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'LABOUR_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->flushHeaders();

        return $u;
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
        $this->get(self::SITE.'/my-business')->assertOk();
    }

    private function workerForm(array $over = []): array
    {
        return $over + ['name' => 'Sunil Perera', 'skills' => ['H.01'], 'experience_years' => '8', 'district' => 'LK-12', 'work_radius_km' => '25',
            'day_rate' => '4500', 'overtime_rate' => '600', 'shift' => 'any', 'available_from' => '', 'notes' => '', 'active' => '1',
            'certificates' => [['name' => 'NVQ Level 3 Welding', 'issuer' => 'TVEC', 'expires_on' => ''], ['name' => '', 'issuer' => '', 'expires_on' => '']]];
    }

    private function request(): string
    {
        $id = $this->postJson('/api/v1/labour-requests', ['title' => 'Welders for warehouse roof', 'description' => 'Need welders for truss fabrication on site in Ja-Ela.',
            'positions' => [['skill' => 'H.01', 'quantity' => 2]], 'district' => 'LK-12', 'area' => 'Ja-Ela', 'start_date' => '2027-03-01', 'end_date' => '2027-03-05',
            'hours' => '8.00–17.00'], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->flushHeaders();

        return $id;
    }

    public function test_workers_offer_and_work_page_from_day_records_to_timesheet(): void
    {
        $this->signIn('+94700002501');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/workers?lang={$l}")->assertOk()->assertSee(__('site.lw_no_workers', [], $l));
        }
        $this->get(self::SITE.'/my-business/workers/new?lang=en')->assertOk()->assertSee('value="H.01"', false);
        $this->post(self::SITE.'/my-business/workers', $this->workerForm(['skills' => []]))->assertSessionHasErrors('skills');
        $this->post(self::SITE.'/my-business/workers', $this->workerForm(['certificates' => [['name' => '', 'issuer' => 'TVEC']]]))->assertSessionHasErrors('certificates.0.name');
        $this->post(self::SITE.'/my-business/workers', $this->workerForm())->assertRedirect();
        $this->post(self::SITE.'/my-business/workers', $this->workerForm(['name' => 'Nimal Silva', 'certificates' => []]))->assertRedirect();
        [$w1, $w2] = LabourWorker::query()->orderBy('name')->get()->all(); // Nimal, Sunil
        $this->assertSame([['name' => 'NVQ Level 3 Welding', 'issuer' => 'TVEC', 'expires_on' => null]], $w2->certificates);

        $rid = $this->request();
        $this->get(self::SITE.'/my-business/labour?lang=ta')->assertOk()->assertSee('Welders for warehouse roof');
        $this->get(self::SITE."/my-business/labour/{$rid}?lang=en")->assertOk()->assertSee('id="offer-form"', false)->assertDontSee('+94700002502');
        $this->post(self::SITE."/my-business/labour/{$rid}/offer", ['rows' => [['worker_id' => '', 'skill' => 'H.01']], 'valid_until' => '2027-03-01'])->assertSessionHasErrors('rows');
        $this->post(self::SITE."/my-business/labour/{$rid}/offer", ['rows' => [['worker_id' => $w2->id, 'skill' => 'H.01', 'day_rate' => '4500'],
            ['worker_id' => $w1->id, 'skill' => 'H.01', 'day_rate' => '4000'], ['worker_id' => '', 'skill' => 'H.01']], 'terms' => 'Transport by us', 'valid_until' => '2027-03-01'])->assertRedirect();
        $offer = LabourOffer::query()->sole();
        $this->assertSame(['8500.00', '42500.00'], [$offer->day_total, $offer->total]);

        $this->postJson("/api/v1/labour-offers/{$offer->id}/accept", [], $this->h($this->customer, true))->assertOk();
        $this->flushHeaders();
        $this->get(self::SITE.'/my-business/labour-offers?lang=en')->assertOk()->assertSee(route('site.biz.lb.work', $rid), false);
        $this->get(self::SITE."/my-business/labour/{$rid}/work?lang=en")->assertOk()->assertSee('Sunil Perera')->assertSee('Nimal Silva');

        $sunil = LabourAssignment::query()->where('worker_id', $w2->id)->sole();
        $this->post(self::SITE."/my-business/labour-assignments/{$sunil->id}/days", ['work_date' => '2027-03-01', 'status' => 'present', 'check_in' => '08:00',
            'check_out' => '18:00', 'overtime_hours' => '1', 'note' => 'Truss 1 done'])->assertRedirect()->assertSessionHas('status', __('site.lw_day_saved', [], 'en'));
        $this->post(self::SITE."/my-business/labour-assignments/{$sunil->id}/days", ['work_date' => '2027-03-01', 'status' => 'present', 'site_code' => '12'])->assertSessionHasErrors('site_code');
        $day = LabourAttendance::query()->sole();
        $this->postJson("/api/v1/labour-attendance/{$day->id}/confirm", ['approve_overtime' => true], $this->h($this->customer))->assertOk();
        $this->flushHeaders();
        // 4,500 + 1 h × 600 = 5,100 in the timesheet once the customer confirms.
        $this->get(self::SITE."/my-business/labour/{$rid}/work?lang=si")->assertOk()->assertSee('5,100.00')->assertSee(__('site.lw_review_confirmed', [], 'si'));

        $this->post(self::SITE."/my-business/labour-assignments/{$sunil->id}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-07', 'reason' => 'Roof needs two more days'])->assertRedirect();
        $change = LabourChange::query()->sole();
        $this->postJson("/api/v1/labour-changes/{$change->id}/approve", [], $this->h($this->customer))->assertOk();
        $this->flushHeaders();
        $this->assertSame('2027-03-07', $sunil->fresh()->end_date->toDateString());

        $this->post(self::SITE."/my-business/labour/{$rid}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => 'A sheet slipped from the roof, nobody hurt.'])->assertRedirect();
        $this->assertSame('near_miss', LabourIncident::query()->sole()->kind);
        $this->post(self::SITE."/my-business/labour-offers/{$offer->id}/message", ['body' => 'Workers arrive at 7.45'])->assertRedirect();
        $this->get(self::SITE."/my-business/labour/{$rid}/work?lang=en")->assertSee('Workers arrive at 7.45')->assertSee('A sheet slipped from the roof');
    }

    public function test_other_providers_and_roles_cannot_reach_workers_offers_or_work(): void
    {
        $w = $this->postJson('/api/v1/me/labour-workers', ['name' => 'Sunil Perera', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500'],
            $this->h($this->provider))->assertCreated()->json('id');
        $rid = $this->request();
        $o = $this->putJson("/api/v1/labour-requests/{$rid}/offer", ['workers' => [['worker_id' => $w, 'skill' => 'H.01', 'day_rate' => '4500']], 'valid_until' => '2027-03-01'],
            $this->h($this->provider))->assertOk()->json('id');
        $this->postJson("/api/v1/labour-offers/{$o}/accept", [], $this->h($this->customer, true))->assertOk();
        $this->flushHeaders();
        $a = LabourAssignment::query()->sole();

        $this->labourProvider('+94700002503');
        $this->signIn('+94700002503');
        $this->get(self::SITE."/my-business/workers/{$w}")->assertNotFound();
        $this->post(self::SITE."/my-business/workers/{$w}", $this->workerForm(['name' => 'Taken over']))->assertNotFound();
        $this->get(self::SITE."/my-business/labour/{$rid}/work")->assertNotFound();
        $this->post(self::SITE."/my-business/labour-assignments/{$a->id}/days", ['work_date' => '2027-03-01', 'status' => 'present'])->assertNotFound();
        $this->post(self::SITE."/my-business/labour-assignments/{$a->id}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-09', 'reason' => 'More work'])->assertNotFound();
        $this->post(self::SITE."/my-business/labour-offers/{$o}/withdraw")->assertNotFound();
        $this->post(self::SITE."/my-business/labour-offers/{$o}/message", ['body' => 'hi'])->assertNotFound();
        $this->post(self::SITE."/my-business/labour/{$rid}/incidents", ['kind' => 'other', 'occurred_on' => '2027-03-01', 'description' => 'Something happened here'])->assertNotFound();
        $this->assertSame([0, 0, 'Sunil Perera'], [LabourAttendance::query()->count(), LabourChange::query()->count(), LabourWorker::query()->find($w)->name]);
        $this->post(self::SITE.'/sign-out');

        $s = $this->person('+94700002504');
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'EMPLOYER'], $this->h($s, true))->assertSuccessful();
        $this->flushHeaders();
        $this->signIn('+94700002504');
        $this->get(self::SITE.'/my-business/workers')->assertNotFound();
        $this->get(self::SITE.'/my-business/labour')->assertNotFound();
    }

    public function test_module_off_stops_new_workers_and_offers_but_keeps_work_readable(): void
    {
        $this->signIn('+94700002501');
        $this->setModule('labour', true, false);
        $this->get(self::SITE.'/my-business/workers/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/workers', $this->workerForm())->assertNotFound();
        $this->get(self::SITE.'/my-business/labour')->assertNotFound();
        $this->get(self::SITE.'/my-business/workers')->assertOk();
        $this->get(self::SITE.'/my-business/labour-offers')->assertOk();
        $this->assertSame(0, LabourWorker::query()->count());
    }
}
