<?php

namespace Tests\Feature\Site;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Trust\Models\ActorBlock;
use App\Domain\Trust\Models\SafetyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051i: a seller reports or blocks the customer from a My business conversation on the website. */
class SiteBusinessSafetyTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $customer;

    private User $provider;

    private string $quoteId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        $this->setModule('safety', true, true);
        $this->customer = $this->person('+94700002901');
        $this->provider = $this->provider('+94700002902');
        $requestId = $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate for my house',
            'description' => 'Need a 12 ft sliding gate with a motor, powder coated black.', 'district' => 'LK-12', 'area' => 'Kiribathgoda',
            'timing' => 'this_month', 'budget_min' => '150000', 'budget_max' => '250000'], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->quoteId = $this->putJson("/api/v1/requests/{$requestId}/quote", ['amount' => '185000', 'price_basis' => 'fixed', 'includes' => 'both',
            'message' => 'Includes motor and fitting.', 'start_in_days' => 5, 'duration_days' => 3], $this->h($this->provider))->assertSuccessful()->json('id');
        $this->flushHeaders();
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function provider(string $phone): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Perera Steel', 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-12']], $this->h($u))->assertOk();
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

    private function target(array $over = []): array
    {
        return $over + ['target_type' => 'conversation', 'target_id' => $this->quoteId, 'conversation_kind' => 'quote'];
    }

    public function test_seller_reports_and_blocks_the_customer_and_unblocks_again(): void
    {
        $this->signIn('+94700002902');
        foreach (['en', 'si', 'ta'] as $l) {
            $this->get(self::SITE."/my-business/quotes/{$this->quoteId}/messages?lang={$l}")->assertOk()
                ->assertSee('id="report-conversation"', false)->assertSee(__('site.sf_conv_title', [], $l));
        }
        $this->post(self::SITE.'/my-business/report', $this->target(['reason' => 'nope']))->assertSessionHasErrors('reason');
        $this->post(self::SITE.'/my-business/report', $this->target(['reason' => 'fee_request', 'details' => 'Asked me to pay a fee first.', 'include_messages' => '1']))
            ->assertSessionHas('status', __('site.sf_thanks'));
        $report = SafetyReport::query()->sole();
        $this->assertSame($this->provider->personalActor->id, $report->reporter_actor_id);
        $this->assertSame($this->customer->personalActor->id, $report->target_actor_id);

        $this->post(self::SITE.'/my-business/blocks', $this->target())->assertSessionHas('status', __('site.sf_blocked'));
        $this->assertTrue(ActorBlock::query()->where('blocker_actor_id', $this->provider->personalActor->id)->where('blocked_actor_id', $this->customer->personalActor->id)->exists());
        $this->get(self::SITE.'/my-business/blocks?lang=en')->assertOk()->assertSee(route('site.biz.safety.unblock', $this->customer->personalActor->id), false);
        $this->post(self::SITE."/my-business/blocks/{$this->customer->personalActor->id}/remove")->assertRedirect(route('site.biz.safety.blocks'));
        $this->assertSame(0, ActorBlock::query()->count());
    }

    public function test_a_seller_cannot_use_someone_elses_conversation(): void
    {
        $this->provider('+94700002903');
        $this->signIn('+94700002903');
        // Not a party to this conversation: answered like it does not exist.
        $this->post(self::SITE.'/my-business/report', $this->target(['reason' => 'spam']))->assertNotFound();
        $this->post(self::SITE.'/my-business/blocks', $this->target())->assertNotFound();
        $this->post(self::SITE.'/my-business/report', $this->target(['conversation_kind' => 'nope', 'reason' => 'spam']))->assertSessionHasErrors('conversation_kind');
        $this->post(self::SITE.'/my-business/blocks', ['target_type' => 'provider', 'target_id' => $this->quoteId])->assertSessionHasErrors('target_type');
        $this->assertSame(0, SafetyReport::query()->count() + ActorBlock::query()->count());
    }

    public function test_module_off_hides_the_menu_and_refuses(): void
    {
        $this->setModule('safety', true, false);
        $this->signIn('+94700002902');
        $this->get(self::SITE."/my-business/quotes/{$this->quoteId}/messages")->assertOk()->assertDontSee('id="report-conversation"', false);
        $this->post(self::SITE.'/my-business/report', $this->target(['reason' => 'spam']))->assertNotFound();
        $this->post(self::SITE.'/my-business/blocks', $this->target())->assertNotFound();
        $this->assertSame(0, SafetyReport::query()->count());
    }

    public function test_a_suspended_seller_can_still_report(): void
    {
        $this->signIn('+94700002902');
        $this->provider->personalActor->update(['status' => 'suspended']);
        $this->post(self::SITE.'/my-business/report', $this->target(['reason' => 'abusive']))->assertSessionHas('status', __('site.sf_thanks'));
        $this->assertSame(1, SafetyReport::query()->count());
    }
}
