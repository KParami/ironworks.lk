<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** IW-148: Home "at a glance" numbers: own records only, counts only. */
class ActivitySummaryTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    private function h(User $u, bool $idem = false): array
    {
        return $this->as($u, $idem) + ['X-Actor-Id' => $u->personalActor->id];
    }

    private function provider(string $phone, string $name): User
    {
        $u = $this->person($phone);
        $this->postJson("/api/v1/actors/{$u->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->h($u, true))->assertSuccessful();
        ActorRole::query()->where('actor_id', $u->personalActor->id)->where('role', 'SERVICE_PROVIDER')->update(['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()]);
        $this->putJson('/api/v1/me/provider-profile', ['public_name' => $name, 'published' => true], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/services', ['services' => [['category' => 'C.12', 'price_basis' => 'quote_only']]], $this->h($u))->assertOk();
        $this->putJson('/api/v1/me/provider-profile/areas', ['districts' => ['LK-12']], $this->h($u))->assertOk();

        return $u;
    }

    public function test_counts_open_requests_and_waiting_quotes_for_the_acting_profile_only(): void
    {
        $customer = $this->person('+94700001020');
        $other = $this->person('+94700001021');
        $p = $this->provider('+94700001022', 'Perera Steel');

        $this->getJson('/api/v1/me/summary', $this->h($customer))->assertOk()
            ->assertExactJson(['data' => ['requests_open' => 0, 'quotes_waiting' => 0, 'orders_active' => 0, 'bookings_active' => 0,
                'inquiries_open' => 0, 'labour_open' => 0, 'applications_active' => 0, 'unread' => 0]]);

        $id = $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Sliding gate please', 'description' => 'Need a sliding gate, 12 feet, black colour.',
            'district' => 'LK-12'], $this->h($customer, true))->assertCreated()->json('id');
        $this->postJson('/api/v1/requests', ['category' => 'C.12', 'title' => 'Another person gate', 'description' => 'Someone else needs a gate too, 10 feet.',
            'district' => 'LK-12'], $this->h($other, true))->assertCreated();
        $this->putJson("/api/v1/requests/{$id}/quote", ['amount' => '200000', 'price_basis' => 'fixed', 'message' => 'All included, two coats.'], $this->h($p))->assertSuccessful();

        $sum = $this->getJson('/api/v1/me/summary', $this->h($customer))->assertOk()->json('data');
        $this->assertSame(1, $sum['requests_open']); // not the other person's request
        $this->assertSame(1, $sum['quotes_waiting']);
        $this->assertGreaterThanOrEqual(1, $sum['unread']); // told about the quote
        foreach ($sum as $v) {
            $this->assertIsInt($v); // numbers only, nothing about the other side
        }
        // The provider's own Home does not count the customer's request.
        $this->assertSame(0, $this->getJson('/api/v1/me/summary', $this->h($p))->json('data.requests_open'));
    }

    public function test_needs_sign_in_and_the_callers_own_profile(): void
    {
        $customer = $this->person('+94700001023');
        $other = $this->person('+94700001024');
        $this->getJson('/api/v1/me/summary', ['X-Actor-Id' => $customer->personalActor->id])->assertUnauthorized();
        // Another person's profile in the header is refused without saying whether it exists.
        $this->getJson('/api/v1/me/summary', $this->as($customer) + ['X-Actor-Id' => $other->personalActor->id])->assertNotFound();
    }
}
