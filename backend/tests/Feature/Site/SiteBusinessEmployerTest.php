<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Employment\Models\JobVacancy;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051g: My business → Employer on the website — vacancies and applications. */
class SiteBusinessEmployerTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $employer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        $this->setModule('employment', true, true);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->employer = $this->withRole('+94700002701', 'EMPLOYER');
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

    private function form(array $over = []): array
    {
        return $over + ['title' => 'Steel fabricator (welder)', 'duties' => 'Fabricate and weld structural steel for warehouse projects in our Ja-Ela yard.',
            'skills' => ['H.01'], 'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time',
            'openings' => '2', 'pay_basis' => 'month', 'pay_min' => '85000', 'pay_max' => '110000', 'requirements' => '', 'safety' => 'PPE provided.', 'benefits' => ''];
    }

    private function worker(string $phone): User
    {
        $w = $this->withRole($phone, 'WORKER');
        $this->putJson('/api/v1/me/worker-profile', ['headline' => 'Welder with 6 years of experience', 'skills' => ['H.01'], 'experience_years' => 6,
            'qualifications' => 'NVQ Level 4 welding', 'languages' => ['si', 'en'], 'districts' => ['LK-12'], 'about' => 'Reliable and careful.'], $this->h($w))->assertOk();
        $this->flushHeaders();

        return $w;
    }

    public function test_vacancy_publish_and_application_steps_with_shared_fields_only(): void
    {
        $this->signIn('+94700002701');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/vacancies?lang={$l}")->assertOk()->assertSee(__('site.emw_none', [], $l));
        }
        $this->get(self::SITE.'/my-business/vacancies/new?lang=en')->assertOk()->assertSee('value="H.01"', false);
        $this->post(self::SITE.'/my-business/vacancies', $this->form(['pay_min' => '']))->assertSessionHasErrors('form'); // pay needed
        $this->post(self::SITE.'/my-business/vacancies', $this->form(['pay_min' => '90000', 'pay_max' => '80000']))->assertSessionHasErrors('form');
        $this->post(self::SITE.'/my-business/vacancies', $this->form())->assertRedirect();
        $v = JobVacancy::query()->sole();
        $this->post(self::SITE."/my-business/vacancies/{$v->id}/publish")->assertSessionHasErrors('form'); // no-fee confirmation required
        $this->assertSame('draft', $v->fresh()->status);
        $this->post(self::SITE."/my-business/vacancies/{$v->id}/publish", ['no_application_fee' => '1'])->assertRedirect();
        $this->assertSame('published', $v->fresh()->status);

        $w = $this->worker('+94700002702');
        $a = $this->postJson("/api/v1/vacancies/{$v->id}/apply", ['share' => ['skills', 'experience_years'], 'note' => 'Available from next week.'], $this->h($w, true))
            ->assertCreated()->json('id');
        $this->flushHeaders();
        $this->get(self::SITE."/my-business/vacancies/{$v->id}?lang=en")->assertOk()->assertSee('Welder with 6 years of experience');
        $page = $this->get(self::SITE."/my-business/applications/{$a}?lang=en")->assertOk()->assertSee('Available from next week.')->assertSee('6');
        // Only what the worker chose to share: not the qualifications or "about", never the phone.
        $this->assertStringNotContainsString('NVQ Level 4 welding', $page->getContent());
        $this->assertStringNotContainsString('Reliable and careful.', $page->getContent());
        $this->assertStringNotContainsString('+94700002702', $page->getContent());
        $this->assertSame('viewed', JobApplication::query()->find($a)->status);

        $this->post(self::SITE."/my-business/applications/{$a}/shortlist")->assertRedirect();
        $this->post(self::SITE."/my-business/applications/{$a}/interview", ['note' => ''])->assertSessionHasErrors('form'); // a note is needed
        $this->post(self::SITE."/my-business/applications/{$a}/interview", ['note' => 'Come on Monday at 10 to our Ja-Ela yard office.'])->assertRedirect();
        $this->post(self::SITE."/my-business/applications/{$a}/offer", ['note' => 'Offer: LKR 95,000 a month, start 15 March.'])->assertRedirect();
        $this->assertSame('offer', JobApplication::query()->find($a)->status);
        $this->post(self::SITE."/my-business/applications/{$a}/message", ['body' => 'Please bring your NVQ certificate.'])->assertRedirect();
        $this->get(self::SITE."/my-business/applications/{$a}?lang=si")->assertOk()->assertSee('Please bring your NVQ certificate.')->assertSee(__('site.jb_st_offer', [], 'si'));

        $this->post(self::SITE."/my-business/vacancies/{$v->id}/pause")->assertRedirect();
        $this->post(self::SITE."/my-business/vacancies/{$v->id}/resume")->assertRedirect();
        $this->post(self::SITE."/my-business/vacancies/{$v->id}/close")->assertRedirect();
        $this->assertSame('closed', $v->fresh()->status);
    }

    public function test_other_employers_and_roles_cannot_reach_vacancies_or_applications(): void
    {
        $vid = $this->postJson('/api/v1/me/vacancies', $this->form(['requirements' => null, 'benefits' => null, 'openings' => 2]), $this->h($this->employer))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/vacancies/{$vid}/publish", ['no_application_fee' => true], $this->h($this->employer))->assertOk();
        $this->flushHeaders();
        $w = $this->worker('+94700002703');
        $a = $this->postJson("/api/v1/vacancies/{$vid}/apply", ['share' => ['skills']], $this->h($w, true))->assertCreated()->json('id');
        $this->flushHeaders();

        $this->withRole('+94700002704', 'EMPLOYER');
        $this->signIn('+94700002704');
        $this->get(self::SITE."/my-business/vacancies/{$vid}")->assertNotFound();
        $this->post(self::SITE."/my-business/vacancies/{$vid}", $this->form(['title' => 'Taken over vacancy']))->assertNotFound();
        $this->post(self::SITE."/my-business/vacancies/{$vid}/close")->assertNotFound();
        $this->get(self::SITE."/my-business/applications/{$a}")->assertNotFound();
        $this->post(self::SITE."/my-business/applications/{$a}/reject")->assertNotFound();
        $this->post(self::SITE."/my-business/applications/{$a}/message", ['body' => 'hi'])->assertNotFound();
        $this->assertSame(['Steel fabricator (welder)', 'published', 'submitted'], [JobVacancy::query()->find($vid)->title, JobVacancy::query()->find($vid)->status,
            JobApplication::query()->find($a)->status]);
        $this->post(self::SITE.'/sign-out');

        // The worker (WORKER role only) has no business section; worker pages stay on the customer side.
        $this->post(self::SITE.'/sign-in', ['phone' => '+94700002703']);
        $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->get(self::SITE.'/my-business/vacancies')->assertRedirect(self::SITE.'/my-business/choose');
    }

    public function test_module_off_stops_new_vacancies_and_publishing(): void
    {
        $this->signIn('+94700002701');
        $this->setModule('employment', true, false);
        $this->get(self::SITE.'/my-business/vacancies/new')->assertNotFound();
        $this->post(self::SITE.'/my-business/vacancies', $this->form())->assertNotFound();
        $this->get(self::SITE.'/my-business/vacancies')->assertOk();
        $this->assertSame(0, JobVacancy::query()->count());
    }
}
