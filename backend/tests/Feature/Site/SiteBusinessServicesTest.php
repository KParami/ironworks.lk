<?php

namespace Tests\Feature\Site;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Jobs\Models\Quote;
use App\Domain\Jobs\Models\QuoteMessage;
use App\Domain\Providers\Models\ProviderProfile;
use App\Http\Middleware\PortalActor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\Support\PublishesConfig;
use Tests\TestCase;

/** IW-051b: My business → Services on the website — the provider side of requests, quotes, messages and the profile. */
class SiteBusinessServicesTest extends TestCase
{
    use ApiTestHelpers, PublishesConfig, RefreshDatabase;

    private const SITE = 'http://localhost';

    private User $customer;

    private User $provider;

    private string $requestId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ironworks.otp.test_code' => '246810']);
        $this->customer = $this->person('+94700002201');
        $this->provider = $this->provider('+94700002202');
        $this->requestId = $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate for my house',
            'description' => 'Need a 12 ft sliding gate with a motor, powder coated black.', 'district' => 'LK-12', 'area' => 'Kiribathgoda',
            'timing' => 'this_month', 'budget_min' => '150000', 'budget_max' => '250000'], $this->h($this->customer, true))->assertCreated()->json('id');
        $this->flushHeaders();
    }

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function provider(string $phone, bool $withProfile = true): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        if ($withProfile) {
            $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Perera Steel', 'published' => true], $this->h($u))->assertOk();
            $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
            $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-12']], $this->h($u))->assertOk();
        }
        $this->flushHeaders();

        return $u;
    }

    private function signIn(string $phone): void
    {
        $this->post(self::SITE.'/sign-in', ['phone' => $phone]);
        $r = $this->post(self::SITE.'/sign-in/code', ['code' => '246810'])->assertRedirect();
        $this->assertStringNotContainsString('/sign-in', (string) $r->headers->get('Location'), 'sign-in did not complete');
    }

    private function quoteForm(array $over = []): array
    {
        return $over + ['amount' => '185000', 'price_basis' => 'fixed', 'includes' => 'both', 'message' => 'Includes motor, fitting and two coats of powder coating.',
            'start_in_days' => '5', 'duration_days' => '3', 'valid_days' => '14'];
    }

    public function test_feed_quote_revise_messages_withdraw_in_three_languages(): void
    {
        $this->signIn('+94700002202');
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertSee(route('site.biz.requests'), false);
        foreach (['en', 'si', 'ta'] as $l) {
            $page = $this->get(self::SITE."/my-business/requests?lang={$l}")->assertOk()->assertSee(__('site.bz_requests', [], $l))
                ->assertSee('Sliding gate for my house')->assertSee('Kiribathgoda');
            foreach (['+94700002201', $this->customer->id, $this->customer->personalActor->id] as $secret) {
                $this->assertStringNotContainsString($secret, $page->getContent());
            }
        }
        $this->get(self::SITE."/my-business/requests/{$this->requestId}?lang=en")->assertOk()->assertSee('150,000.00')->assertSee('id="quote-form"', false);

        // Validation: same rules as the API, plus no zero price and no markup.
        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm(['amount' => '0']))->assertSessionHasErrors('amount');
        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm(['message' => '<b>Call me</b> now please']))->assertSessionHasErrors('message');
        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm(['price_basis' => 'per_unit']))->assertSessionHasErrors('form');
        $this->assertSame(0, Quote::query()->count());

        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm())->assertRedirect()->assertSessionHas('status', __('site.bz_quote_sent', [], 'en'));
        $q = Quote::query()->sole();
        $this->assertSame(['185000.00', 1, $this->provider->personalActor->id], [$q->amount, $q->version, $q->provider_actor_id]);
        // The customer sees it through the normal API.
        $this->getJson("/api/v1/requests/{$this->requestId}", $this->h($this->customer))->assertOk()->assertJsonPath('quotes.0.amount', '185000.00');
        $this->flushHeaders();

        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm(['amount' => '175000']))->assertRedirect();
        $this->assertSame(['175000.00', 2], [$q->fresh()->amount, $q->fresh()->version]);
        $this->get(self::SITE.'/my-business/quotes?lang=si')->assertOk()->assertSee('175,000.00')->assertSee(__('site.bz_qstatus_active', [], 'si'));

        $this->post(self::SITE."/my-business/quotes/{$q->id}/messages", ['body' => 'I can visit on Saturday to measure.'])->assertRedirect();
        $this->postJson("/api/v1/quotes/{$q->id}/messages", ['body' => 'Saturday is fine.'], $this->h($this->customer))->assertCreated();
        $this->flushHeaders();
        $this->get(self::SITE."/my-business/quotes/{$q->id}/messages?lang=en")->assertOk()->assertSee('I can visit on Saturday to measure.')
            ->assertSee('Saturday is fine.')->assertSee(__('site.bz_customer', [], 'en'))->assertDontSee('+94700002201');
        $this->assertSame(2, QuoteMessage::query()->count());

        $this->post(self::SITE."/my-business/quotes/{$q->id}/withdraw")->assertRedirect();
        $this->assertSame('withdrawn', $q->fresh()->status);
    }

    public function test_profile_services_and_areas_are_edited_with_the_app_rules(): void
    {
        $p = $this->provider('+94700002203', false);
        $this->signIn('+94700002203');
        $this->get(self::SITE.'/my-business/profile?lang=en')->assertOk()->assertSee('id="profile-missing"', false)->assertSee(__('site.bz_missing_profile', [], 'en'))
            ->assertDontSee('id="services-card"', false);
        $this->get(self::SITE.'/my-business/requests?lang=en')->assertOk()->assertSee('id="feed-blocked"', false);

        $this->post(self::SITE.'/my-business/profile', ['public_name' => '<x>', 'published' => '1'])->assertSessionHasErrors('public_name');
        $this->post(self::SITE.'/my-business/profile', ['public_name' => 'Silva Gates', 'bio' => 'Gates and grilles since 2005.', 'years_experience' => '20',
            'base_district' => 'LK-12', 'published' => '1'])->assertRedirect();
        $this->post(self::SITE.'/my-business/profile/services', ['rows' => [
            ['category' => 'C.12', 'price_basis' => 'starting', 'price_amount' => '95000', 'unit' => '', 'note' => 'Powder coated'],
            ['category' => '', 'price_basis' => 'quote_only'],
        ]])->assertRedirect();
        $this->post(self::SITE.'/my-business/profile/services', ['rows' => [['category' => 'C.12', 'price_basis' => 'fixed'], ['category' => 'C.12', 'price_basis' => 'fixed']]])
            ->assertSessionHasErrors('form');
        $this->post(self::SITE.'/my-business/profile/areas', ['districts' => ['LK-12', 'LK-11']])->assertRedirect();
        $this->post(self::SITE.'/my-business/profile/areas', ['districts' => ['LK-99x']])->assertSessionHasErrors('districts.0');

        $prof = ProviderProfile::query()->where('actor_id', $p->personalActor->id)->sole();
        $this->assertSame(['Silva Gates', true, ['C.12'], ['LK-11', 'LK-12']], [$prof->public_name, $prof->published,
            $prof->services()->with('category')->get()->map(fn ($s) => $s->category->code)->all(), $prof->areas()->pluck('district')->sort()->values()->all()]);
        $this->get(self::SITE.'/my-business/profile?lang=ta')->assertOk()->assertSee('id="profile-listed"', false)->assertSee(__('site.bz_listed', [], 'ta'));
        $this->get(self::SITE.'/my-business/requests?lang=en')->assertOk()->assertSee('Sliding gate for my house');
    }

    public function test_other_providers_and_other_roles_cannot_reach_the_work(): void
    {
        $this->signIn('+94700002202');
        $this->get(self::SITE."/my-business/requests/{$this->requestId}")->assertOk(); // a page view opens the only profile
        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm())->assertRedirect();
        $q = Quote::query()->sole();
        $this->post(self::SITE.'/sign-out');

        // Another provider in a different district: no request page, no quote thread, no withdrawal.
        $far = $this->person('+94700002204');
        $this->postJson("/api/v1/actors/{$far->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($far, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $far->personalActor->id)->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => 'Jaffna Works', 'published' => true], $this->h($far))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($far))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-41']], $this->h($far))->assertOk();
        $this->flushHeaders();
        $this->signIn('+94700002204');
        $this->get(self::SITE.'/my-business')->assertOk();
        $this->get(self::SITE."/my-business/requests/{$this->requestId}")->assertNotFound();
        $this->get(self::SITE."/my-business/quotes/{$q->id}/messages")->assertNotFound();
        $this->post(self::SITE."/my-business/quotes/{$q->id}/withdraw")->assertNotFound();
        $this->post(self::SITE."/my-business/quotes/{$q->id}/messages", ['body' => 'hello'])->assertNotFound();
        $this->assertSame('active', $q->fresh()->status);
        $this->post(self::SITE.'/sign-out');

        // The customer (no selling role) cannot open the provider pages at all.
        $this->signIn('+94700002201');
        $this->get(self::SITE.'/my-business/requests')->assertRedirect(self::SITE.'/my-business/choose');
        $this->post(self::SITE.'/sign-out');

        // A supplier-only profile has no Services section.
        $s = $this->person('+94700002205');
        $this->postJson("/api/v1/actors/{$s->personalActor->id}/roles", ['role' => 'MATERIAL_SUPPLIER'], $this->h($s, true))->assertSuccessful();
        $this->flushHeaders();
        $this->signIn('+94700002205');
        $this->get(self::SITE.'/my-business?lang=en')->assertOk()->assertDontSee(route('site.biz.requests'), false);
        $this->get(self::SITE.'/my-business/requests')->assertNotFound();
        $this->get(self::SITE.'/my-business/profile')->assertNotFound();
    }

    public function test_suspended_profile_can_read_but_not_quote_and_module_switch_is_respected(): void
    {
        $this->signIn('+94700002202');
        $this->get(self::SITE.'/my-business')->assertOk();
        $this->assertSame($this->provider->personalActor->id, session(PortalActor::SESSION_KEY));
        $this->provider->personalActor->update(['status' => 'suspended']);
        $this->get(self::SITE.'/my-business/requests?lang=en')->assertOk();
        $this->from(self::SITE."/my-business/requests/{$this->requestId}")->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm())
            ->assertRedirect(self::SITE."/my-business/requests/{$this->requestId}");
        $this->assertSame(0, Quote::query()->count());
        $this->provider->personalActor->update(['status' => 'active']);

        $this->setModule('jobs', true, false);
        $this->get(self::SITE.'/my-business/requests')->assertNotFound();
        $this->setModule('jobs', true, true);
        $this->setModule('quotes', true, false);
        $this->post(self::SITE."/my-business/requests/{$this->requestId}/quote", $this->quoteForm())->assertNotFound();
        $this->assertSame(0, Quote::query()->count());
    }
}
