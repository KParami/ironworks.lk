<?php

namespace Tests\Feature\Site;

use App\Domain\Catalog\Models\Category;
use App\Domain\Employment\Models\JobApplication;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Models\SafetyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-095w: report and block on the website (shown on listing pages while `safety` is on). */
class SiteSafetyTest extends TestCase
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
        $this->setModule('safety', true, true);
        $e = $this->person('+94700000971');
        $h = fn (bool $idem = false) => $this->as($e, $idem) + ['X-Actor-Id' => $e->personalActor->id];
        $this->postJson("/api/v1/actors/{$e->personalActor->id}/roles", ['role' => 'EMPLOYER'], $h(true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $e->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->vacancy = $this->postJson('/api/v1/me/vacancies', [
            'title' => 'Steel fabricator (welder)', 'duties' => 'Fabricate and weld structural steel for warehouse projects in our yard.',
            'district' => 'LK-12', 'town' => 'Ja-Ela', 'work_type' => 'on_site', 'shift' => 'day', 'employment_type' => 'full_time', 'pay_basis' => 'negotiable',
        ], $h())->assertCreated()->json('id');
        $this->postJson("/api/v1/me/vacancies/{$this->vacancy}/publish", ['no_application_fee' => true], $h())->assertOk();
        $this->employer = $e;
        $this->flushHeaders();
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    public function test_report_and_block_from_a_listing_page(): void
    {
        $this->get(self::SITE."/jobs/{$this->vacancy}?lang=en")->assertOk()->assertDontSee(__('site.sf_title', [], 'en'));   // signed out
        $this->post(self::SITE.'/report', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'scam'])->assertRedirect();
        $this->assertSame(0, SafetyReport::query()->count());

        $this->signIn('+94700000972');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/jobs/{$this->vacancy}?lang={$l}")->assertOk()->assertSee(__('site.sf_title', [], $l))->assertSee(__('site.sf_tip', [], $l));
        }
        $this->post(self::SITE.'/report', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'nope'])->assertSessionHasErrors('reason');
        $this->post(self::SITE.'/report', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'fee_request', 'details' => 'Asked for LKR 5,000.'])
            ->assertRedirect()->assertSessionHas('status', __('site.sf_thanks', [], 'ta'));
        $this->assertTrue(SafetyReport::query()->sole()->urgent);
        $this->post(self::SITE.'/report', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'spam'])->assertSessionHasErrors('safety');

        $this->post(self::SITE."/blocks/{$this->employer->personalActor->id}")->assertRedirect();
        $this->assertSame(1, ActorBlock::query()->count());
        $this->get(self::SITE.'/my-blocks?lang=en')->assertOk()->assertSee(__('site.sf_unblock', [], 'en'));
        // Blocked: applying is refused with the neutral message.
        $this->post(self::SITE.'/my-worker-profile', ['become_worker' => '1']);
        $this->post(self::SITE.'/my-worker-profile', ['headline' => 'Welder']);
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => []])->assertSessionHasErrors(['form' => __('errors.safety.blocked', [], 'en')]);

        $this->post(self::SITE."/blocks/{$this->employer->personalActor->id}/remove")->assertRedirect(route('site.safety.blocks'));
        $this->assertSame(0, ActorBlock::query()->count());
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => []])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_hidden_on_own_content_and_when_switched_off(): void
    {
        $this->signIn('+94700000971');   // the employer
        $this->get(self::SITE."/jobs/{$this->vacancy}?lang=en")->assertOk()->assertDontSee(__('site.sf_title', [], 'en'));
        $this->post(self::SITE.'/sign-out');

        $this->signIn('+94700000973');
        $this->setModule('safety', false, false);
        $this->get(self::SITE."/jobs/{$this->vacancy}?lang=en")->assertOk()->assertDontSee(__('site.sf_title', [], 'en'));
        $this->get(self::SITE.'/?lang=en')->assertDontSee(route('site.safety.blocks'), false);
        $this->post(self::SITE.'/report', ['target_type' => 'job_vacancy', 'target_id' => $this->vacancy, 'reason' => 'scam'])->assertNotFound();
        $this->post(self::SITE."/blocks/{$this->employer->personalActor->id}")->assertNotFound();
    }

    public function test_report_and_block_from_inside_a_conversation(): void
    {
        $this->signIn('+94700000974');
        $this->post(self::SITE.'/my-worker-profile', ['become_worker' => '1']);
        $this->post(self::SITE.'/my-worker-profile', ['headline' => 'Welder']);
        $this->post(self::SITE."/jobs/{$this->vacancy}/apply", ['share' => []])->assertRedirect();
        $a = JobApplication::query()->sole();
        $this->post(self::SITE."/my-job-applications/{$a->id}/message", ['body' => 'When is the interview?']);
        $this->get(self::SITE."/my-job-applications/{$a->id}?lang=en")->assertOk()->assertSee(__('site.sf_conv_title', [], 'en'))->assertSee(__('site.sf_include_messages', [], 'en'));

        $this->post(self::SITE.'/report', ['target_type' => 'conversation', 'target_id' => $a->id, 'conversation_kind' => 'job_application', 'reason' => 'abusive', 'include_messages' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $r = SafetyReport::query()->sole();
        $this->assertSame($this->employer->personalActor->id, $r->target_actor_id);
        $this->assertSame('When is the interview?', $r->evidence[0]['body']);

        $this->post(self::SITE.'/blocks', ['target_type' => 'conversation', 'target_id' => $a->id, 'conversation_kind' => 'job_application'])->assertRedirect();
        $this->assertSame($this->employer->personalActor->id, ActorBlock::query()->sole()->blocked_actor_id);
        // Someone outside the conversation gets 404.
        $this->post(self::SITE.'/sign-out');
        $this->signIn('+94700000975');
        $this->post(self::SITE.'/blocks', ['target_type' => 'conversation', 'target_id' => $a->id, 'conversation_kind' => 'job_application'])->assertNotFound();
    }
}
