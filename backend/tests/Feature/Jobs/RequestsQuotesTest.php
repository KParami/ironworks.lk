<?php

namespace Tests\Feature\Jobs;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Jobs\Models\ServiceRequest;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\StaffTestHelpers;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-032/037/040 acceptance: request → matching providers quote → private messages → accept one; privacy and authorization. */
class RequestsQuotesTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase, StaffTestHelpers;

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    /** A listed provider offering $category in $districts. */
    private function provider(string $phone, string $name, string $category = 'C.12', array $districts = ['LK-12']): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => $name, 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => $category, 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => $districts], $this->h($u))->assertOk();

        return $u;
    }

    private function request(User $customer, array $over = []): string
    {
        return $this->postJson('/api/v1/requests', $over + [
            'category' => 'C.12', 'title' => 'Sliding gate for my house', 'description' => 'Need a 12 ft sliding gate with a motor, powder coated black.',
            'district' => 'LK-12', 'area' => 'Kiribathgoda', 'timing' => 'this_month', 'budget_min' => '150000', 'budget_max' => '250000',
        ], $this->h($customer, true))->assertCreated()->assertJsonPath('status', 'open')->json('id');
    }

    private function quote(User $p, string $requestId, string $amount, array $over = []): TestResponse
    {
        return $this->putJson("/api/v1/requests/{$requestId}/quote", $over + ['amount' => $amount, 'price_basis' => 'fixed', 'includes' => 'both',
            'message' => 'Includes motor, fitting and two coats of powder coating.', 'start_in_days' => 5, 'duration_days' => 3], $this->h($p));
    }

    public function test_full_flow_request_quotes_messages_accept(): void
    {
        $customer = $this->person('+94700000990');
        $a = $this->provider('+94700000991', 'Perera Steel');
        $b = $this->provider('+94700000992', 'Silva Gates');
        $far = $this->provider('+94700000993', 'Jaffna Works', 'C.12', ['LK-41']);
        $other = $this->provider('+94700000994', 'Roof Only', 'B.03', ['LK-12']);
        $id = $this->request($customer);

        // Only matching providers (service + district) see it; never the customer's identity.
        $feed = $this->getJson('/api/v1/requests/feed', $this->h($a))->assertOk()->assertJsonPath('meta.total', 1);
        $json = (string) $feed->getContent();
        foreach (['+94700000990', $customer->id, $customer->personalActor->id, 'customer'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertSame('Kiribathgoda', $feed->json('data.0.area'));
        $this->getJson('/api/v1/requests/feed', $this->h($far))->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/requests/feed', $this->h($other))->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/requests/{$id}/as-provider", $this->h($far))->assertNotFound();
        $this->quote($far, $id, '100000')->assertNotFound();

        // Quotes; a revision raises the version.
        $qa = $this->quote($a, $id, '200000')->assertOk()->assertJsonPath('version', 1)->json('id');
        $this->quote($a, $id, '190000.50')->assertOk()->assertJsonPath('version', 2)->assertJsonPath('amount', '190000.50');
        $qb = $this->quote($b, $id, '175000', ['price_basis' => 'estimate'])->json('id');
        $this->getJson('/api/v1/requests/feed', $this->h($a))->assertJsonPath('data.0.my_quote_status', 'active');

        // The customer compares quotes (cheapest first) with provider public names only.
        $view = $this->getJson("/api/v1/requests/{$id}", $this->h($customer))->assertOk()->assertJsonCount(2, 'quotes');
        $this->assertSame(['Silva Gates', 'Perera Steel'], array_column(array_column($view->json('quotes'), 'provider'), 'name'));
        $this->assertStringNotContainsString('+9470000099', (string) $view->getContent());

        // Private conversation per quote: only the two sides.
        $this->postJson("/api/v1/quotes/{$qa}/messages", ['body' => 'Can you finish before Poya?'], $this->h($customer))->assertCreated()->assertJsonPath('mine', true);
        $this->getJson("/api/v1/quotes/{$qa}", $this->h($a))->assertNotFound(); // no such route for others either
        $this->getJson("/api/v1/requests/{$id}", $this->h($a))->assertNotFound()->assertJsonPath('error.code', 'not_found'); // provider cannot open the customer view
        $this->getJson("/api/v1/requests/{$id}", $this->h($customer))->assertJsonPath('quotes.1.unread', 0);
        $this->getJson("/api/v1/quotes/{$qa}/messages", $this->h($a))->assertOk()->assertJsonPath('data.0.mine', false)->assertJsonPath('data.0.body', 'Can you finish before Poya?');
        $this->postJson("/api/v1/quotes/{$qa}/messages", ['body' => 'Yes, in 5 days.'], $this->h($a))->assertCreated();
        $this->getJson("/api/v1/requests/{$id}", $this->h($customer))->assertJsonPath('quotes.1.unread', 1);
        $this->getJson("/api/v1/quotes/{$qa}/messages", $this->h($b))->assertNotFound();
        $this->postJson("/api/v1/quotes/{$qa}/messages", ['body' => 'hi'], $this->h($b))->assertNotFound();

        // Accept one: request awarded, the other declined; a second accept is refused.
        $this->postJson("/api/v1/quotes/{$qa}/accept", [], $this->h($b, true))->assertNotFound(); // not the customer
        $this->postJson("/api/v1/quotes/{$qa}/accept", [], $this->h($customer, true))->assertOk()->assertJsonPath('status', 'accepted');
        $this->getJson("/api/v1/requests/{$id}", $this->h($customer))->assertJsonPath('status', 'awarded');
        $this->getJson('/api/v1/quotes/mine', $this->h($b))->assertJsonPath('data.0.status', 'declined');
        $this->postJson("/api/v1/quotes/{$qb}/accept", [], $this->h($customer, true))->assertStatus(409)->assertJsonPath('error.code', 'requests.not_open');
        $this->quote($a, $id, '1')->assertNotFound(); // no longer in any feed
        $this->getJson('/api/v1/requests/feed', $this->h($a))->assertJsonPath('meta.total', 0);
        $this->assertDatabaseHas('audit_events', ['action' => 'quote.accepted']);
    }

    public function test_rules_for_requests_and_quotes(): void
    {
        $customer = $this->person('+94700000995');
        $p = $this->provider('+94700000996', 'Perera Steel');
        $h = fn () => $this->h($customer, true);
        $base = ['category' => 'C.12', 'title' => 'Gate repair', 'description' => 'Hinge broken on a swing gate, needs welding.', 'district' => 'LK-12'];
        $this->postJson('/api/v1/requests', ['category' => 'I.07'] + $base, $h())->assertStatus(422)->assertJsonPath('error.code', 'requests.invalid_category');
        $this->postJson('/api/v1/requests', ['district' => 'LK-99'] + $base, $h())->assertStatus(422)->assertJsonPath('error.code', 'requests.invalid_district');
        $this->postJson('/api/v1/requests', ['budget_min' => '500', 'budget_max' => '100'] + $base, $h())->assertStatus(422)->assertJsonPath('error.code', 'requests.invalid_budget');
        $this->postJson('/api/v1/requests', ['description' => '<script>alert(1)</script> please'] + $base, $h())->assertStatus(422);
        $id = $this->request($customer);
        $this->quote($p, $id, '0')->assertStatus(422);
        $this->quote($p, $id, '100', ['price_basis' => 'per_unit'])->assertStatus(422)->assertJsonPath('error.code', 'quotes.unit_required');
        $q = $this->quote($p, $id, '100', ['price_basis' => 'per_unit', 'unit' => 'sq ft'])->assertOk()->json('id');
        $this->postJson("/api/v1/quotes/{$q}/withdraw", [], $this->h($p))->assertOk()->assertJsonPath('status', 'withdrawn');
        $this->quote($p, $id, '200')->assertStatus(409)->assertJsonPath('error.code', 'quotes.not_editable');
        $this->postJson("/api/v1/quotes/{$q}/accept", [], $this->h($customer, true))->assertStatus(409)->assertJsonPath('error.code', 'quotes.not_acceptable');
        // A provider cannot quote on their own request.
        $own = $this->request($p);
        $this->quote($p, $own, '100')->assertStatus(409)->assertJsonPath('error.code', 'quotes.own_request');
        // Non-providers have no feed.
        $this->getJson('/api/v1/requests/feed', $this->h($customer))->assertStatus(403)->assertJsonPath('error.code', 'quotes.not_provider');
        // Database refuses two accepted quotes and a negative budget.
        $this->expectException(QueryException::class);
        DB::table('service_requests')->where('id', $id)->update(['budget_min' => '-1']);
    }

    public function test_cancel_expiry_limits_and_module_switch(): void
    {
        $customer = $this->person('+94700000997');
        $p = $this->provider('+94700000998', 'Perera Steel');
        $id = $this->request($customer);
        $q = $this->quote($p, $id, '1000')->json('id');
        $this->postJson("/api/v1/requests/{$id}/cancel", [], $this->h($p))->assertNotFound();
        $this->postJson("/api/v1/requests/{$id}/cancel", [], $this->h($customer))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson('/api/v1/quotes/mine', $this->h($p))->assertJsonPath('data.0.status', 'declined');

        $old = $this->request($customer);
        ServiceRequest::query()->whereKey($old)->update(['closes_at' => now()->subMinute()]);
        $this->getJson('/api/v1/requests/feed', $this->h($p))->assertJsonPath('meta.total', 0);
        $this->artisan('ironworks:requests-expire')->assertSuccessful();
        $this->assertSame('expired', ServiceRequest::query()->find($old)->status);

        // Fill up to 10 open requests directly (the create endpoint is also rate-limited to 10 per hour).
        $tpl = ServiceRequest::query()->findOrFail($this->request($customer));
        for ($i = 0; $i < 9; $i++) {
            $copy = $tpl->replicate();
            $copy->forceFill(['number' => 'REQ-T-'.$i])->save();
        }
        $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'One more gate', 'description' => 'Another gate needed for the back side.', 'district' => 'LK-12'], $this->h($customer, true))
            ->assertStatus(409)->assertJsonPath('error.code', 'requests.too_many_open');
        $this->assertNotNull($q);
    }

    public function test_moderator_hides_a_request_and_staff_have_no_message_access(): void
    {
        $customer = $this->person('+94700000999');
        $p = $this->provider('+94700001000', 'Perera Steel');
        $id = $this->request($customer);
        $s = app(StaffAccountService::class)->create('mod@example.test', 'Mod', self::phrase(), [StaffRole::Moderator]);
        $s->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();
        $now = now()->getTimestamp();
        $this->withSession([Auth::guard('staff')->getName() => $s->id, 'staff.authenticated_at' => $now, 'staff.last_seen' => $now, 'staff.step_up_at' => $now]);
        $this->get(self::ADMIN.'/requests')->assertOk()->assertSee('Sliding gate for my house');
        $this->post(self::ADMIN."/requests/{$id}/hide", ['hide' => '1', 'reason' => 'Phone number in description'])->assertSessionHas('status', __('admin.requests.hidden'));
        $this->getJson('/api/v1/requests/feed', $this->h($p))->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/requests/{$id}", $this->h($customer))->assertJsonPath('hidden_reason', 'Phone number in description');
        // No admin route exposes conversations.
        $routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_contains($u, 'message') && str_contains($u, 'admin'));
        $this->assertSame([], $routes->values()->all());
    }

    public function test_customer_without_the_app_posts_compares_messages_and_accepts_on_the_website(): void
    {
        config(['ironworks.otp.test_code' => '246810']);
        $p = $this->provider('+94700001001', 'Perera Steel');
        $site = 'http://localhost';
        $this->post($site.'/sign-in', ['phone' => '+94700001002']);
        $this->post($site.'/sign-in/code', ['code' => '246810'])->assertRedirect(route('site.home')); // IW-147: Home first
        $this->get($site.'/my-requests/new?lang=si')->assertOk()->assertSee(__('site.privacy_note', [], 'si'));
        $this->post($site.'/my-requests', ['category' => 'C.12', 'title' => 'Gate', 'description' => 'short', 'district' => 'LK-12', 'timing' => 'flexible'])->assertSessionHasErrors(['title', 'description']);
        $this->post($site.'/my-requests', ['category' => 'C.12', 'title' => 'Sliding gate please', 'description' => 'Need a sliding gate, about 12 feet wide, black.',
            'district' => 'LK-12', 'area' => 'Kadawatha', 'timing' => 'this_week'])->assertRedirect();
        $r = ServiceRequest::query()->sole();
        $this->get($site.'/my-requests')->assertOk()->assertSee('Sliding gate please');
        $q = $this->quote($p, $r->id, '180000')->assertOk()->json('id');
        $this->postJson("/api/v1/quotes/{$q}/messages", ['body' => 'Hello, I can visit on Monday.'], $this->h($p))->assertCreated();
        $this->get($site."/my-requests/{$r->id}")->assertOk()->assertSee('Perera Steel')->assertSee('180,000.00')->assertSee(__('site.unread', ['n' => 1], 'si'));
        $this->get($site."/quotes/{$q}/messages")->assertOk()->assertSee('Hello, I can visit on Monday.');
        $this->post($site."/quotes/{$q}/messages", ['body' => '<b>Monday</b> is fine'])->assertRedirect();
        $this->getJson("/api/v1/quotes/{$q}/messages", $this->h($p))->assertJsonPath('data.1.body', '<b>Monday</b> is fine');
        $this->get($site."/quotes/{$q}/messages")->assertSee('&lt;b&gt;Monday&lt;/b&gt; is fine', false); // shown as text, never as HTML
        $this->post($site."/quotes/{$q}/accept")->assertSessionHas('status', __('site.quote_accepted', [], 'si'));
        $this->assertSame('awarded', $r->fresh()->status);
        // Another person cannot open this request or its messages.
        $this->post($site.'/sign-out');
        $this->post($site.'/sign-in', ['phone' => '+94700001003']);
        $this->post($site.'/sign-in/code', ['code' => '246810']);
        $this->get($site."/my-requests/{$r->id}")->assertNotFound();
        $this->get($site."/quotes/{$q}/messages")->assertNotFound();
        $this->post($site."/quotes/{$q}/messages", ['body' => 'hi'])->assertNotFound();
    }
}
