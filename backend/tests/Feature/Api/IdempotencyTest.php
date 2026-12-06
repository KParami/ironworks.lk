<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Idempotency-Key behaviour (API-07, TECH3-03) on a real create endpoint. */
class IdempotencyTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    private array $body = ['legal_name' => 'Perera Steel Works', 'business_type' => 'sole_proprietor'];

    public function test_key_is_required(): void
    {
        $this->postJson('/api/v1/organizations', $this->body, $this->as($this->person('0700000701')))
            ->assertStatus(400)->assertJsonPath('error.code', 'idempotency.key_required');
        $this->assertSame(0, Organization::count());
    }

    public function test_retry_with_same_key_returns_the_original_result_once(): void
    {
        $headers = $this->as($this->person('0700000702')) + ['Idempotency-Key' => 'retry-key-0000000001'];

        $first = $this->postJson('/api/v1/organizations', $this->body, $headers)->assertCreated();
        $second = $this->postJson('/api/v1/organizations', $this->body, $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, Organization::count());
    }

    public function test_same_key_with_different_body_is_rejected(): void
    {
        $headers = $this->as($this->person('0700000703')) + ['Idempotency-Key' => 'reuse-key-0000000001'];
        $this->postJson('/api/v1/organizations', $this->body, $headers)->assertCreated();

        $this->postJson('/api/v1/organizations', ['legal_name' => 'Other', 'business_type' => 'other'], $headers)
            ->assertStatus(409)->assertJsonPath('error.code', 'idempotency.key_reused');
        $this->assertSame(1, Organization::count());
    }

    public function test_keys_belong_to_one_user(): void
    {
        $key = ['Idempotency-Key' => 'shared-key-000000001'];
        $this->postJson('/api/v1/organizations', $this->body, $this->as($this->person('0700000704')) + $key)->assertCreated();
        $this->postJson('/api/v1/organizations', $this->body, $this->as($this->person('0700000705')) + $key)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

        $this->assertSame(2, Organization::count());
    }

    public function test_failed_request_releases_the_key(): void
    {
        $headers = $this->as($this->person('0700000706')) + ['Idempotency-Key' => 'fail-key-00000000001'];
        $this->postJson('/api/v1/organizations', ['legal_name' => 'X'], $headers)->assertStatus(422);

        $this->postJson('/api/v1/organizations', ['legal_name' => 'X'], $headers)->assertStatus(422); // runs again, not 409
    }

    public function test_key_expires_after_24_hours(): void
    {
        $headers = $this->as($this->person('0700000707')) + ['Idempotency-Key' => 'old-key-000000000001'];
        $this->postJson('/api/v1/organizations', $this->body, $headers)->assertCreated();
        $this->travel(25)->hours();

        $this->postJson('/api/v1/organizations', $this->body, $this->as(User::first()) + ['Idempotency-Key' => 'old-key-000000000001'])
            ->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, Organization::count());
    }
}
