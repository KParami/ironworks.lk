<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use App\Support\ActorContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** X-Actor-Id handling (INT-01, T-04, FR-ID-08). Real token auth arrives in IW-012; here we act as the user. */
class ActorContextMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $echo = fn () => response()->json(['actor' => app(ActorContext::class)->actor->id]);
        Route::middleware('actor')->group(function () use ($echo) {
            Route::get('/api/v1/_test/actor', $echo);
            Route::post('/api/v1/_test/actor', $echo);
        });
        Route::middleware('actor:allow-suspended')->post('/api/v1/_test/appeal', $echo);
    }

    private function user(string $phone): User
    {
        return app(AccountService::class)->findOrCreateByPhone($phone);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/_test/actor')->assertStatus(401)->assertJsonPath('error.code', 'auth.unauthenticated');
    }

    public function test_requires_a_valid_actor_header(): void
    {
        $this->actingAs($this->user('0700000301'))
            ->getJson('/api/v1/_test/actor', ['X-Actor-Id' => 'not-a-uuid'])
            ->assertStatus(400)->assertJsonPath('error.code', 'actor.required');
    }

    public function test_own_personal_actor_is_accepted(): void
    {
        $user = $this->user('0700000302');

        $this->actingAs($user)
            ->getJson('/api/v1/_test/actor', ['X-Actor-Id' => $user->personalActor->id])
            ->assertOk()->assertJsonPath('actor', $user->personalActor->id);
    }

    public function test_someone_elses_actor_and_unknown_ids_look_the_same(): void
    {
        $alice = $this->user('0700000303');
        $bob = $this->user('0700000304');

        $other = $this->actingAs($bob)->getJson('/api/v1/_test/actor', ['X-Actor-Id' => $alice->personalActor->id]);
        $unknown = $this->actingAs($bob)->getJson('/api/v1/_test/actor', ['X-Actor-Id' => (string) Str::uuid()]);

        $other->assertNotFound()->assertJsonPath('error.code', 'actor.not_found');
        $unknown->assertNotFound()->assertJsonPath('error.code', 'actor.not_found');
    }

    public function test_business_member_can_act_for_business_until_revoked(): void
    {
        $owner = $this->user('0700000305');
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Z', 'business_type' => 'other']);
        $staff = $this->user('0700000306');
        $members = app(MembershipService::class);
        $members->accept($staff, $members->invite($owner, $org, $staff, OrgRole::QuotationStaff));

        $this->actingAs($staff)->postJson('/api/v1/_test/actor', [], ['X-Actor-Id' => $org->actor->id])->assertOk();

        $members->revoke($owner, Membership::where('user_id', $staff->id)->sole());
        $this->actingAs($staff)->postJson('/api/v1/_test/actor', [], ['X-Actor-Id' => $org->actor->id])->assertNotFound();
    }

    public function test_suspended_account_can_read_and_appeal_but_not_start_new_actions(): void
    {
        $user = $this->user('0700000307');
        $user->update(['status' => User::STATUS_SUSPENDED]);
        $headers = ['X-Actor-Id' => $user->personalActor->id];

        $this->actingAs($user)->getJson('/api/v1/_test/actor', $headers)->assertOk();
        $this->actingAs($user)->postJson('/api/v1/_test/actor', [], $headers)->assertForbidden()->assertJsonPath('error.code', 'account.suspended');
        $this->actingAs($user)->postJson('/api/v1/_test/appeal', [], $headers)->assertOk();
    }

    public function test_suspended_actor_blocks_new_actions(): void
    {
        $user = $this->user('0700000308');
        $user->personalActor->update(['status' => 'suspended']);

        $this->actingAs($user)
            ->postJson('/api/v1/_test/actor', [], ['X-Actor-Id' => $user->personalActor->id])
            ->assertForbidden()->assertJsonPath('error.code', 'actor.suspended');
    }

    public function test_error_messages_are_localized(): void
    {
        $user = $this->user('0700000309');

        $si = $this->actingAs($user)->getJson('/api/v1/_test/actor', ['X-Actor-Id' => 'x', 'Accept-Language' => 'si'])->json('error.message');
        $this->assertSame(__('errors.actor.required', [], 'si'), $si);
        $this->assertNotSame(__('errors.actor.required', [], 'en'), $si);
    }
}
