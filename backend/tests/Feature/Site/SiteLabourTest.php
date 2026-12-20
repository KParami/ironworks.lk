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

/** IW-092w: labour supply on the website for customers (request, compare, accept, messages, attendance review, timesheet). */
class SiteLabourTest extends TestCase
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
        $p = $this->person('+94700000941');
        $this->postJson("/api/v1/actors/{$p->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->ph(true, $p))->assertSuccessful();
        ActorRole::query()->where('actor_id', $p->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->worker = $this->postJson('/api/v1/me/labour-workers', ['name' => 'Sunil Perera', 'skills' => ['H.01'], 'experience_years' => 6, 'district' => 'LK-12',
            'day_rate' => '4500', 'overtime_rate' => '700'], $this->ph(false, $p))->assertCreated()->json('id');
        $this->provider = $p;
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
        return $over + ['title' => 'Welders for warehouse roof', 'description' => 'Truss fabrication on site in Ja-Ela.', 'skill' => ['H.01', '', '', '', ''],
            'quantity' => [1, 1, 1, 1, 1], 'district' => 'LK-12', 'area' => 'Ja-Ela', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'hours' => '8.00–17.00'];
    }

    public function test_menu_and_form_follow_the_switch_in_three_languages(): void
    {
        $this->get(self::SITE.'/?lang=si')->assertOk()->assertSee(__('site.lab_hire', [], 'si'))->assertSee(route('site.labour.create'), false);
        $this->get(self::SITE.'/labour/new')->assertRedirect();                       // sign in first
        $this->signIn('+94700000942');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/labour/new?lang={$l}")->assertOk()->assertSee(__('site.lab_new', [], $l))->assertSee(__('site.lab_pay_note', [], $l))
                // IW-135: step-by-step form — four steps, each named in the visitor's language
                ->assertSee('data-wizard', false)->assertSee('data-step="4"', false)
                ->assertSee(__('site.wz_lab_1', [], $l))->assertSee(__('site.wz_lab_4', [], $l))->assertSee(__('site.wz_add_skill', [], $l));
        }
        $this->setModule('labour', false, false);
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.labour.create'), false);
        $this->get(self::SITE.'/labour/new')->assertNotFound();
        $this->post(self::SITE.'/labour', $this->form())->assertStatus(403);
        $this->assertSame(0, LabourRequest::query()->count());
    }

    public function test_customer_requests_accepts_and_reviews_attendance_on_the_web(): void
    {
        $this->post(self::SITE.'/labour', $this->form())->assertRedirect();
        $this->assertSame(0, LabourRequest::query()->count());

        $this->signIn('+94700000943');
        $this->post(self::SITE.'/labour', $this->form(['skill' => ['', '', '', '', '']]))->assertSessionHasErrors('form');
        $this->post(self::SITE.'/labour', $this->form(['title' => '<b>Hi</b> there']))->assertSessionHasErrors('title');
        $this->post(self::SITE.'/labour', $this->form(['start_date' => '2027-02-20']))->assertSessionHasErrors('form');
        $this->post(self::SITE.'/labour', $this->form())->assertRedirect();
        $r = LabourRequest::query()->sole();
        $this->assertSame([['skill' => 'H.01', 'quantity' => 1]], $r->positions);
        $this->get(self::SITE.'/labour')->assertOk()->assertSee($r->number);

        $offer = $this->putJson("/api/v1/labour-requests/{$r->id}/offer", ['workers' => [['worker_id' => $this->worker, 'skill' => 'H.01', 'day_rate' => '4500']],
            'valid_until' => '2027-03-01', 'terms' => 'Wages weekly.'], $this->ph())->assertOk()->json('id');
        $page = $this->get(self::SITE."/labour/{$r->id}?lang=en")->assertOk()->assertSee('Sunil Perera')->assertSee('LKR 9,000.00')->assertSee(__('site.lab_accept', [], 'en'));
        $this->assertStringNotContainsString('+94700000941', $page->getContent());

        // Private messages with that provider.
        $this->post(self::SITE."/labour-offers/{$offer}/message", ['body' => 'Please bring welding screens.'])->assertRedirect();
        $this->get(self::SITE."/labour/{$r->id}?offer={$offer}")->assertSee('Please bring welding screens.');
        $this->post(self::SITE."/labour-offers/{$offer}/accept")->assertRedirect(route('site.labour.work', $r->id));
        $this->assertSame('awarded', $r->fresh()->status);

        // Provider records a day with overtime; customer confirms and approves it.
        $as = LabourAssignment::query()->sole();
        $day = $this->postJson("/api/v1/labour-assignments/{$as->id}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'check_in' => '08:00',
            'check_out' => '19:00', 'overtime_hours' => '2'], $this->ph())->assertOk()->json('id');
        $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->assertOk()->assertSee('Sunil Perera')->assertSee(__('site.lab_review_pending', [], 'en'));
        $this->post(self::SITE."/labour-days/{$day}/dispute", ['note' => ''])->assertSessionHasErrors();
        $this->post(self::SITE."/labour-days/{$day}/confirm", ['approve_overtime' => '1'])->assertRedirect(route('site.labour.work', $r->id));
        $this->get(self::SITE."/labour/{$r->id}/work")->assertSee('5,900.00');
    }

    public function test_other_people_cannot_see_or_act_on_a_request(): void
    {
        $this->signIn('+94700000944');
        $this->post(self::SITE.'/labour', $this->form())->assertRedirect();
        $r = LabourRequest::query()->sole();
        $offer = $this->putJson("/api/v1/labour-requests/{$r->id}/offer", ['workers' => [['worker_id' => $this->worker, 'skill' => 'H.01', 'day_rate' => '4500']],
            'valid_until' => '2027-03-01'], $this->ph())->assertOk()->json('id');

        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000945');
        $this->get(self::SITE."/labour/{$r->id}")->assertNotFound();
        $this->get(self::SITE."/labour/{$r->id}/work")->assertNotFound();
        $this->post(self::SITE."/labour-offers/{$offer}/accept")->assertNotFound();
        $this->post(self::SITE."/labour-offers/{$offer}/message", ['body' => 'Hello'])->assertNotFound();
        $this->post(self::SITE."/labour/{$r->id}/cancel")->assertSessionHasErrors('form');
        $this->assertSame('open', $r->fresh()->status);
        $this->get(self::SITE.'/labour')->assertOk()->assertDontSee($r->number);
    }
}
