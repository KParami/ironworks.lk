<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-094w: public vacancy board and the worker's profile/application pages on the website. */
class SiteJobTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $employer;

    private string $vacancy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Colombo'));
        config(['ironworks.otp.test_code' => '246810']);
        Category::query()->where('module', 'labour')->update(['enabled' => true]);
        $this->setModule('employment', true, true);
        $e = $this->person('+94700000991');
        $this->postJson("/api/v1/actors/{$e->personalActor->id}/roles", ['role' => 'EMPLOYER'], $this->eh(true, $e))->assertSuccessful();
        ActorRole::query()->where('actor_id', $e->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->vacancy = $this->postJson('/api/v1/me/vacancies', [
            'title' => 'Steel fabricator (welder)', 'duties' => 'Fabricate and weld structural steel for warehouse projects in our yard.',
            'skills' => ['H.01'], 'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time',
            'pay_basis' => 'month', 'pay_min' => '85000', 'pay_max' => '110000',
        ], $this->eh(false, $e))->assertCreated()->json('id');
        $this->postJson("/api/v1/me/vacancies/{$this->vacancy}/publish", ['no_application_fee' => true], $this->eh(false, $e))->assertOk();
        $this->employer = $e;
        $this->flushHeaders();
    }

    private function eh(bool $idem = false, ?User $u = null): array
    {
        $u ??= $this->employer;

        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_public_board_in_three_languages_and_module_switch(): void
    {
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/jobs?lang={$l}")->assertOk()->assertSee('Steel fabricator (welder)')->assertSee(__('site.jb_no_fee', [], $l))->assertSee('85,000.00');
            $page = $this->get(self::SITE."/jobs/{$this->vacancy}?lang={$l}")->assertOk()->assertSee(__('site.jb_sign_in_to_apply', [], $l))->getContent();
            $this->assertStringNotContainsString('+94700000991', $page);
        }
        $this->get(self::SITE.'/jobs?district=LK-11')->assertOk()->assertDontSee('Steel fabricator (welder)');
        $this->get(self::SITE.'/jobs?skill=H.01&employment_type=full_time')->assertOk()->assertSee('Steel fabricator (welder)');

        $this->setModule('employment', false, false);
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.jobs.index'), false);
        $this->get(self::SITE.'/jobs')->assertNotFound();
        $this->get(self::SITE."/jobs/{$this->vacancy}")->assertNotFound();
    }

    public function test_worker_profile_apply_with_chosen_fields_and_withdraw(): void
    {
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => ['skills']])->assertRedirect();
        $this->assertSame(0, JobApplication::query()->count());

        $this->signIn('+94700000992');
        $this->get(self::SITE."/jobs/{$this->vacancy}?lang=en")->assertOk()->assertSee(__('site.jb_need_profile', [], 'en'));
        $this->get(self::SITE.'/my-worker-profile?lang=en')->assertOk()->assertSee(__('site.jb_become_worker', [], 'en'));
        $this->post(self::SITE.'/my-worker-profile', ['headline' => 'Welder'])->assertSessionHasErrors('form');   // not a worker yet
        $this->post(self::SITE.'/my-worker-profile', ['become_worker' => '1'])->assertRedirect();
        $this->post(self::SITE.'/my-worker-profile', ['headline' => '<b>x</b>'])->assertSessionHasErrors('headline');
        $this->post(self::SITE.'/my-worker-profile', ['headline' => 'Welder with 6 years of experience', 'skills' => ['H.01'], 'experience_years' => 6,
            'qualifications' => 'NVQ Level 4 welding', 'districts' => ['LK-12'], 'alerts' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(self::SITE.'/my-worker-profile')->assertOk()->assertSee('NVQ Level 4 welding');

        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => ['skills'], 'note' => 'Available next week.'])->assertRedirect();
        $a = JobApplication::query()->sole();
        $this->assertEqualsCanonicalizing(['headline', 'skills'], array_keys($a->shared));   // qualifications were not ticked
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => []])->assertSessionHasErrors('form');
        $this->getJson("/api/v1/job-applications/{$a->id}", $this->eh())->assertOk()->assertJsonMissingPath('shared.qualifications');

        $this->get(self::SITE.'/my-job-applications')->assertOk()->assertSee($a->number);
        $this->get(self::SITE."/my-job-applications/{$a->id}?lang=en")->assertOk()->assertSee(__('site.jb_st_viewed', [], 'en'));
        $this->post(self::SITE."/my-job-applications/{$a->id}/message", ['body' => 'Is PPE provided?'])->assertRedirect();
        $this->getJson("/api/v1/job-applications/{$a->id}/messages", $this->eh())->assertJsonPath('data.0.body', 'Is PPE provided?');
        $this->post(self::SITE."/my-job-applications/{$a->id}/accept")->assertSessionHasErrors('form');   // no offer yet
        $this->post(self::SITE."/my-job-applications/{$a->id}/withdraw")->assertRedirect();
        $this->assertSame('withdrawn', $a->fresh()->status);
    }

    public function test_other_people_cannot_open_an_application(): void
    {
        $this->signIn('+94700000993');
        $this->post(self::SITE.'/my-worker-profile', ['become_worker' => '1']);
        $this->post(self::SITE.'/my-worker-profile', ['headline' => 'Fitter']);
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => []])->assertRedirect();
        $a = JobApplication::query()->sole();
        $this->post(self::SITE.'/sign-out');

        $this->signIn('+94700000994');
        $this->get(self::SITE."/my-job-applications/{$a->id}")->assertNotFound();
        $this->post(self::SITE."/my-job-applications/{$a->id}/withdraw")->assertNotFound();
        $this->assertSame('submitted', $a->fresh()->status);
    }
}
