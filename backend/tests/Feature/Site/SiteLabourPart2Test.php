<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Labour\Models\LabourAssignment;
use App\Domain\Labour\Models\LabourAttendance;
use App\Domain\Labour\Models\LabourChange;
use App\Domain\Labour\Models\LabourIncident;
use App\Domain\Labour\Models\LabourRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-099w: labour part 2 on the website — keep looking, finish hiring, site code, changes, incidents (customer side). */
class SiteLabourPart2Test extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $provider;

    private string $sunil;

    private string $kamal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->setModule('labour', true, true);
        $p = $this->person('+94700000951');
        $this->postJson("/api/v1/actors/{$p->personalActor->id}/roles", ['role' => 'LABOUR_PROVIDER'], $this->ph(true, $p))->assertSuccessful();
        ActorRole::query()->where('actor_id', $p->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->provider = $p;
        $this->sunil = $this->worker('Sunil Perera');
        $this->kamal = $this->worker('Kamal Silva');
        $this->flushHeaders();
    }

    private function worker(string $name): string
    {
        return $this->postJson('/api/v1/me/labour-workers', ['name' => $name, 'skills' => ['H.01'], 'district' => 'LK-12', 'day_rate' => '4500', 'overtime_rate' => '700'],
            $this->ph())->assertCreated()->json('id');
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

    /** Customer request for two welders, 1–2 March; the provider offers Sunil only. */
    private function requestWithOffer(): array
    {
        $this->post(self::SITE.'/labour', ['title' => 'Welders for warehouse roof', 'description' => 'Truss fabrication on site in Ja-Ela.', 'skill' => ['H.01', '', '', '', ''],
            'quantity' => [2, 1, 1, 1, 1], 'district' => 'LK-12', 'area' => 'Ja-Ela', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'hours' => '8.00–17.00'])->assertRedirect();
        $r = LabourRequest::query()->latest('created_at')->firstOrFail();
        $offer = $this->putJson("/api/v1/labour-requests/{$r->id}/offer", ['workers' => [['worker_id' => $this->sunil, 'skill' => 'H.01', 'day_rate' => '4500']],
            'valid_until' => '2027-03-01'], $this->ph())->assertOk()->json('id');
        $this->flushHeaders();

        return [$r, $offer];
    }

    public function test_customer_keeps_looking_uses_the_site_code_handles_changes_and_reports_an_incident(): void
    {
        $this->signIn('+94700000952');
        [$r, $offer] = $this->requestWithOffer();

        // Keep looking: the request stays open, cancel disappears, finish hiring appears (three languages).
        $this->post(self::SITE."/labour-offers/{$offer}/accept", ['keep_open' => '1'])->assertRedirect(route('site.labour.show', $r->id));
        $this->assertSame('open', $r->fresh()->status);
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/labour/{$r->id}?lang={$l}")->assertOk()->assertSee(__('site.lab_partly_filled', [], $l))->assertSee(__('site.lab_finish', [], $l))
                ->assertDontSee(__('site.cancel_request', [], $l));
        }
        $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->assertOk()->assertSee('Still needed: 1 worker')->assertSee(__('site.lab_site_code_make', [], 'en'));

        // Site code: shown once in the response, never cached; the provider records the day with it.
        $res = $this->post(self::SITE."/labour/{$r->id}/site-code?lang=en")->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(1, preg_match('/id="site-code-value"><strong>(\d{6})<\/strong>/', $res->getContent(), $m));
        $this->get(self::SITE."/labour/{$r->id}/work")->assertDontSee($m[1]);
        $as = LabourAssignment::query()->sole();
        $this->postJson("/api/v1/labour-assignments/{$as->id}/attendance", ['work_date' => '2027-03-01', 'status' => 'present', 'overtime_hours' => '0', 'site_code' => $m[1]],
            $this->ph())->assertOk();
        $this->flushHeaders();
        $this->assertTrue(LabourAttendance::query()->sole()->site_code_verified);
        $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->assertSee(__('site.lab_code_verified', [], 'en'));

        // The provider proposes Kamal from 2 March; declining needs a reason; approving swaps the worker.
        $change = $this->postJson("/api/v1/labour-assignments/{$as->id}/changes", ['kind' => 'replacement', 'new_worker_id' => $this->kamal, 'from_date' => '2027-03-02',
            'reason' => 'Sunil is needed elsewhere'], $this->ph())->assertCreated()->json('id');
        $this->flushHeaders();
        $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->assertSee('Sunil Perera → Kamal Silva from 2027-03-02')->assertSee(__('site.lab_approve', [], 'en'));
        $this->post(self::SITE."/labour-changes/{$change}/decline", ['note' => ''])->assertSessionHasErrors('note');
        $this->post(self::SITE."/labour-changes/{$change}/approve")->assertRedirect(route('site.labour.work', $r->id));
        $this->assertSame('approved', LabourChange::query()->findOrFail($change)->status);
        $kamalAs = LabourAssignment::query()->where('worker_id', $this->kamal)->sole();
        $this->assertSame('2027-03-01', $as->fresh()->end_date->toDateString());

        // Extension proposal by the customer (the provider must approve), then removal of Kamal.
        $this->post(self::SITE."/labour-workers/{$kamalAs->id}/extend", ['new_end_date' => '2027-03-03', 'reason' => 'One more day'])->assertRedirect();
        $this->assertSame('pending', LabourChange::query()->where('kind', 'extension')->sole()->status);
        $this->get(self::SITE."/labour/{$r->id}/work?lang=en")->assertSee(__('site.lab_withdraw', [], 'en'));
        $ext = LabourChange::query()->where('kind', 'extension')->sole()->id;
        $this->post(self::SITE."/labour-changes/{$ext}/cancel")->assertRedirect();
        $this->post(self::SITE."/labour-workers/{$kamalAs->id}/remove", ['from_date' => '2027-03-02', 'reason' => 'Not needed'])->assertRedirect();
        $this->assertSame('cancelled', LabourChange::query()->findOrFail($ext)->status);
        $this->assertSame(1, LabourChange::query()->where('assignment_id', $kamalAs->id)->where('kind', 'removal')->count());
        $this->assertNotNull($kamalAs->fresh()->released_at);

        // Safety incident: too short is refused; a real one is listed.
        $this->post(self::SITE."/labour/{$r->id}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => 'short'])->assertSessionHasErrors('description');
        $this->post(self::SITE."/labour/{$r->id}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => '<b>x</b> slipped on the ladder'])
            ->assertSessionHasErrors('description');
        $this->post(self::SITE."/labour/{$r->id}/incidents", ['kind' => 'near_miss', 'occurred_on' => '2027-03-01', 'description' => 'A worker slipped on the scaffold ladder.'])
            ->assertRedirect();
        $this->assertSame(1, LabourIncident::query()->count());
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/labour/{$r->id}/work?lang={$l}")->assertSee('A worker slipped on the scaffold ladder.')->assertSee(__('site.lab_inc_near_miss', [], $l))
                ->assertSee(__('site.lab_incident_emergency', [], $l));
        }

        // Finish hiring awards the request with what was accepted.
        $this->post(self::SITE."/labour/{$r->id}/finish")->assertRedirect(route('site.labour.show', $r->id));
        $this->assertSame('awarded', $r->fresh()->status);
    }

    public function test_other_people_cannot_use_part_two_actions(): void
    {
        $this->signIn('+94700000953');
        [$r, $offer] = $this->requestWithOffer();
        $this->post(self::SITE."/labour-offers/{$offer}/accept", ['keep_open' => '1'])->assertRedirect();
        $as = LabourAssignment::query()->sole();
        $change = $this->postJson("/api/v1/labour-assignments/{$as->id}/changes", ['kind' => 'extension', 'new_end_date' => '2027-03-03', 'reason' => 'Roof needs more time'],
            $this->ph())->assertCreated()->json('id');
        $this->flushHeaders();

        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000954');
        $res = $this->post(self::SITE."/labour/{$r->id}/site-code");
        $res->assertRedirect()->assertSessionHasErrors('form');
        $this->assertStringNotContainsString('site-code-value', (string) $res->getContent());
        $this->post(self::SITE."/labour/{$r->id}/finish")->assertSessionHasErrors('form');
        $this->post(self::SITE."/labour/{$r->id}/incidents", ['kind' => 'injury', 'occurred_on' => '2027-03-01', 'description' => 'Something happened on site.'])->assertNotFound();
        $this->post(self::SITE."/labour-workers/{$as->id}/remove", ['from_date' => '2027-03-01', 'reason' => 'Not needed'])->assertNotFound();
        $this->post(self::SITE."/labour-workers/{$as->id}/extend", ['new_end_date' => '2027-03-03', 'reason' => 'More'])->assertNotFound();
        $this->post(self::SITE."/labour-changes/{$change}/approve")->assertNotFound();
        $this->post(self::SITE.'/labour-changes/00000000-0000-4000-8000-000000000000/approve')->assertNotFound();

        $this->assertSame('open', $r->fresh()->status);
        $this->assertSame('pending', LabourChange::query()->findOrFail($change)->status);
        $this->assertSame(0, LabourIncident::query()->count());
        $this->assertNull($as->fresh()->released_at);

        // Signed out: every action sends the visitor to sign in.
        $this->post(self::SITE.'/sign-out');
        $this->post(self::SITE."/labour/{$r->id}/finish")->assertRedirect();
        $this->assertSame('open', $r->fresh()->status);
    }
}
