<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Api\ApiTestHelpers;
use Tests\TestCase;

/** ADR-017: modes shown in /me; the server never trusts the app's mode (forced provider mode is refused). */
class ProviderModeTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $ok = fn () => response()->json(['ok' => true]);
        Route::middleware(['auth:api', 'actor', 'provider'])->get('/api/v1/_test/provider', $ok);
        Route::middleware(['auth:api', 'actor', 'provider:setup'])->get('/api/v1/_test/provider-setup', $ok);
        Route::middleware(['auth:api', 'actor', 'provider:active,TOOL_RENTAL_PROVIDER'])->get('/api/v1/_test/rental', $ok);
    }

    /** @return array<string, string> */
    private function h(User $u, string $actorId): array
    {
        return $this->as($u) + ['X-Actor-Id' => $actorId];
    }

    private function setProviderStatus(string $actorId, string $status): void
    {
        ActorRole::query()->where('actor_id', $actorId)->where('role', 'SERVICE_PROVIDER')->update(['status' => $status]);
    }

    public function test_me_shows_modes_derived_from_roles(): void
    {
        $user = $this->person('+94700000201');
        $actor = $user->personalActor->id;
        $this->getJson('/api/v1/me', $this->as($user))
            ->assertJsonPath('actors.0.available_modes', ['customer'])->assertJsonPath('actors.0.provider_status', 'none');

        $this->postJson("/api/v1/actors/{$actor}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($user, true))->assertCreated();
        $this->getJson('/api/v1/me', $this->as($user))
            ->assertJsonPath('actors.0.available_modes', ['customer', 'provider'])->assertJsonPath('actors.0.provider_status', 'pending_verification');

        $this->setProviderStatus($actor, 'active');
        $this->getJson('/api/v1/me', $this->as($user))->assertJsonPath('actors.0.provider_status', 'active');

        $this->setProviderStatus($actor, 'suspended');
        $this->getJson('/api/v1/me', $this->as($user))
            ->assertJsonPath('actors.0.available_modes', ['customer'])->assertJsonPath('actors.0.provider_status', 'suspended');
    }

    public function test_forced_provider_mode_is_refused_until_the_role_is_active(): void
    {
        $user = $this->person('+94700000202');
        $actor = $user->personalActor->id;

        // Customer only: the app could pretend to be in provider mode — the API refuses.
        $this->getJson('/api/v1/_test/provider', $this->h($user, $actor))->assertForbidden()->assertJsonPath('error.code', 'provider.required');
        $this->getJson('/api/v1/_test/provider-setup', $this->h($user, $actor))->assertForbidden();

        // Pending verification: setup screens only.
        $this->postJson("/api/v1/actors/{$actor}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($user, true))->assertCreated();
        $this->getJson('/api/v1/_test/provider', $this->h($user, $actor))->assertForbidden();
        $this->getJson('/api/v1/_test/provider-setup', $this->h($user, $actor))->assertOk();

        // Verified: full provider endpoints, but only for the roles a route names.
        $this->setProviderStatus($actor, 'active');
        $this->getJson('/api/v1/_test/provider', $this->h($user, $actor))->assertOk();
        $this->getJson('/api/v1/_test/rental', $this->h($user, $actor))->assertForbidden();

        // Suspended provider role: refused again.
        $this->setProviderStatus($actor, 'suspended');
        $this->getJson('/api/v1/_test/provider', $this->h($user, $actor))->assertForbidden();
    }

    public function test_provider_mode_belongs_to_the_selected_profile_not_the_person(): void
    {
        $owner = $this->person('+94700000203');
        $other = $this->person('+94700000204');
        $personal = $owner->personalActor->id;
        $this->postJson("/api/v1/actors/{$personal}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($owner, true))->assertCreated();
        $this->setProviderStatus($personal, 'active');

        // The owner's business has no provider role → refused when acting as the business.
        $orgId = $this->postJson('/api/v1/organizations', ['legal_name' => 'Mode Test Steel', 'business_type' => 'private_company'], $this->as($owner, true))->json('id');
        $orgActor = Organization::query()->findOrFail($orgId)->actor->id;
        $this->getJson('/api/v1/me', $this->as($owner))->assertJsonPath('actors.1.available_modes', ['customer']);
        $this->getJson('/api/v1/_test/provider', $this->h($owner, $orgActor))->assertForbidden();

        // Someone else cannot borrow the owner's provider profile (unknown actor → 404).
        $this->getJson('/api/v1/_test/provider', $this->h($other, $personal))->assertNotFound();
    }

    public function test_message_is_translated(): void
    {
        $user = $this->person('+94700000205');
        foreach (['si', 'ta'] as $loc) {
            $msg = $this->getJson('/api/v1/_test/provider', $this->h($user, $user->personalActor->id) + ['Accept-Language' => $loc])->json('error.message');
            $this->assertNotSame(__('errors.provider.required', [], 'en'), $msg);
        }
    }
}
