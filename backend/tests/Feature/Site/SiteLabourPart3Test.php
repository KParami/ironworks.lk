<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-100w: labour part 3 on the website — request details, stated certificates, offline/location marks, week and month totals. */
class SiteLabourPart3Test extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $provider;

    private string $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->setModule('labour', true, true);
        $p = $this->person('+94700000961');
        $this->postJson("/api/v1/actors/{$p->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->ph(true, $p))->assertSuccessful();
        ActorRole::query()->where('actor_id', $p->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->provider = $p;
        $this->worker = $this->postJson('/api/v1/me/labour-workers', ['name' => 'Sunil Perera', 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500',
            'certificates' => [['name' => 'NVQ Level 3 Welding', 'issuer' => 'TVEC'], ['name' => 'First aid', 'expires_on' => '2026-06-30']], 'work_radius_km' => 25],
            $this->ph())->assertCreated()->json('id');
        $this->flushHeaders();
    }

    private function ph(bool $idem = false, ?User $u = null): array
    {
        $u ??= $this->provider;

        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    private function form(array $over = []): array
    {
        return $over + ['title' => 'Night welders for roof', 'description' => 'Truss fabrication on site in Ja-Ela.', 'skill' => ['H.01', '', '', '', ''],
            'quantity' => [1, 1, 1, 1, 1], 'district' => 'LK-12', 'area' => 'Ja-Ela', 'start_date' => '2027-03-01', 'end_date' => '2027-03-10', 'hours' => '20.00–05.00'];
    }

    public function test_request_details_certificates_marks_and_period_totals(): void
    {
        $this->signIn('+94700000962');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/labour/new?lang={$l}")->assertOk()->assertSee(__('site.lab_provides', [], $l))->assertSee(__('site.lab_shift_night', [], $l))
                ->assertSee(__('site.lab_urgent', [], $l));
        }
        $this->post(self::SITE.'/labour', $this->form(['provides' => ['meals', 'spa']]))->assertSessionHasErrors('provides.1');
        $this->post(self::SITE.'/labour', $this->form(['qualifications' => '<script>x</script>']))->assertSessionHasErrors('qualifications');
        $this->post(self::SITE.'/labour', $this->form(['shift' => 'evening']))->assertSessionHasErrors('shift');
        $this->assertSame(0, LabourRequest::query()->count());
        $this->post(self::SITE.'/labour', $this->form(['shift' => 'night', 'urgent' => '1', 'long_term' => '1', 'qualifications' => 'NVQ Level 3 welding',
            'provides' => ['meals', 'transport']]))->assertRedirect();
        $r = LabourRequest::query()->sole();
        $this->assertSame(['night', true, true, ['transport', 'meals']], [$r->shift, $r->urgent, $r->long_term, $r->provides]);

        $offer = $this->putJson("/api/v1/labour-requests/{$r->id}/offer", ['workers' => [['worker_id' => $this->worker, 'skill' => 'H.01', 'day_rate' => '4500']],
            'valid_until' => '2027-03-01'], $this->ph())->assertOk()->json('id');
        $this->flushHeaders();
        $page = $this->get(self::SITE."/labour/{$r->id}?lang=en")->assertOk()->assertSee('Urgent')->assertSee('Night shift')->assertSee('Long term')
            ->assertSee('Transport')->assertSee('Meals')->assertSee('NVQ Level 3 welding')
            ->assertSee(__('site.lab_certs_stated', [], 'en'))->assertSee('NVQ Level 3 Welding (TVEC)')->assertSee('First aid')->assertSee('— expired', false);
        // The radius (25 km) stays with the provider: check the visible text only, not the id (a random UUID may contain "25").
        $this->assertStringNotContainsString('25', (string) str($page->getContent())->betweenFirst('id="certs-', '</span>')->after('">'));
        $this->post(self::SITE."/labour-offers/{$offer}/accept")->assertRedirect();
        $as = LabourAssignment::query()->sole();

        // Provider sends one day made offline with a consented location, and confirmed days in two weeks.
        $this->travelTo(Carbon::parse('2027-03-09 18:00', 'Asia/Colombo'));
        $d1 = $this->postJson("/api/v1/labour-assignments/{$as->id}/attendance", ['work_date' => '2027-03-08', 'status' => 'present', 'device_recorded_at' => '2027-03-08T15:00:00Z',
            'location' => ['lat' => 7.0612, 'lng' => 79.8957, 'accuracy_m' => 20, 'captured_at' => '2027-03-08T14:40:00Z'], 'location_consent' => true], $this->ph())->assertOk()->json('id');
        $d2 = $this->postJson("/api/v1/labour-assignments/{$as->id}/attendance", ['work_date' => '2027-03-02', 'status' => 'half_day'], $this->ph())->assertOk()->json('id');
        $this->flushHeaders();
        $this->post(self::SITE."/labour-days/{$d1}/confirm")->assertRedirect();
        $this->post(self::SITE."/labour-days/{$d2}/confirm")->assertRedirect();
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/labour/{$r->id}/work?lang={$l}")->assertOk()->assertSee(__('site.lab_by_week', [], $l))->assertSee(__('site.lab_by_month', [], $l))
                ->assertSee(__('site.lab_entered_offline', ['time' => '2027-03-08 20:30'], $l))
                ->assertSee(__('site.lab_location_at', ['lat' => '7.0612', 'lng' => '79.8957', 'm' => 20], $l));
        }
        $work = $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->getContent();
        $weeks = (string) str($work)->between('id="sheet-weeks"', '</table>');
        $this->assertStringContainsString('Week from 2027-03-01', $weeks);
        $this->assertStringContainsString('Week from 2027-03-08', $weeks);
        $this->assertStringContainsString('2,250.00', $weeks);
        $this->assertStringContainsString('4,500.00', $weeks);
        $this->assertStringContainsString('6,750.00', $work);

        // Another signed-in person still cannot open the work page.
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000963');
        $this->get(self::SITE."/labour/{$r->id}/work")->assertNotFound();
        $this->get(self::SITE."/labour/{$r->id}")->assertNotFound();
    }
}
