<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Business accounts, members and roles over the API (FR-ID-02/03/04, QA-01 negative cases). */
class BusinessApiTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    private function createBusiness(User $owner, array $extra = []): array
    {
        return $this->postJson('/api/v1/organizations', ['legal_name' => 'Silva Engineering (Pvt) Ltd', 'business_type' => 'private_company'] + $extra, $this->as($owner, true))
            ->assertCreated()->json();
    }

    private function inviteAndAccept(User $owner, string $orgId, User $member, string $role): string
    {
        $this->postJson("/api/v1/organizations/{$orgId}/members", ['phone' => $member->phone_e164, 'org_role' => $role], $this->as($owner, true))
            ->assertStatus(202);
        $membershipId = Membership::where('user_id', $member->id)->where('organization_id', $orgId)->value('id');
        $this->postJson("/api/v1/memberships/{$membershipId}/accept", [], $this->as($member))->assertOk();

        return $membershipId;
    }

    public function test_create_business_returns_private_view_without_br_number(): void
    {
        $owner = $this->person('0700000801');
        $org = $this->createBusiness($owner, ['br_number' => 'PV-TEST-0002']);

        $this->assertSame('owner', $org['my_role']);
        $this->assertTrue($org['has_br_number']);
        $this->assertArrayNotHasKey('br_number', $org);
        $this->assertStringNotContainsString('PV-TEST-0002', json_encode($org));

        $actors = $this->getJson('/api/v1/me', $this->as($owner))->json('actors');
        $this->assertContains($org['actor_id'], array_column($actors, 'id'));
        $this->assertContains($org['id'], array_column($actors, 'organization_id'));
    }

    public function test_business_is_invisible_to_outsiders(): void
    {
        $org = $this->createBusiness($this->person('0700000802'));
        $outsider = $this->as($this->person('0700000803'));

        $this->getJson("/api/v1/organizations/{$org['id']}", $outsider)->assertNotFound();
        $this->getJson("/api/v1/organizations/{$org['id']}/members", $outsider)->assertNotFound();
        $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => '0700000804', 'org_role' => 'manager'], $outsider + ['Idempotency-Key' => 'outsider-key-0000001'])
            ->assertNotFound();
    }

    public function test_invite_accept_and_member_list_with_masked_phones(): void
    {
        $owner = $this->person('0700000805', 'Sunil');
        $staff = $this->person('0700000806', 'Kamal');
        $org = $this->createBusiness($owner);

        $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => '070 000 0806', 'org_role' => 'quotation_staff'], $this->as($owner, true))
            ->assertStatus(202)->assertJson(['status' => 'accepted']);

        $invites = $this->getJson('/api/v1/me/invitations', $this->as($staff))->assertOk()->json('data');
        $this->assertCount(1, $invites);
        $this->assertSame('Silva Engineering (Pvt) Ltd', $invites[0]['organization_name']);

        $this->postJson("/api/v1/memberships/{$invites[0]['membership_id']}/accept", [], $this->as($staff))->assertOk()->assertJsonPath('status', 'active');

        $members = $this->getJson("/api/v1/organizations/{$org['id']}/members", $this->as($staff))->assertOk()->json('data');
        $this->assertCount(2, $members);
        $this->assertSame(['+9470*****05', '+9470*****06'], array_column($members, 'phone_masked'));
        $this->assertStringNotContainsString('700000806', json_encode($members));
    }

    public function test_invite_answer_is_the_same_for_unknown_numbers_and_creates_no_account(): void
    {
        $owner = $this->person('0700000807');
        $org = $this->createBusiness($owner);
        $usersBefore = User::count();

        $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => '0700000899', 'org_role' => 'manager'], $this->as($owner, true))
            ->assertStatus(202)->assertJson(['status' => 'accepted']);

        $this->assertSame($usersBefore, User::count());
        $this->assertSame(1, Membership::where('organization_id', $org['id'])->count());
    }

    public function test_invites_are_rate_limited_per_business(): void
    {
        $owner = $this->person('0700000808');
        $org = $this->createBusiness($owner);

        for ($i = 0; $i < MembershipService::INVITES_PER_DAY; $i++) {
            $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => sprintf('07000009%02d', $i), 'org_role' => 'supervisor'], $this->as($owner, true))->assertStatus(202);
        }
        $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => '0700000990', 'org_role' => 'supervisor'], $this->as($owner, true))
            ->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    }

    public function test_staff_cannot_invite_or_change_roles(): void
    {
        $owner = $this->person('0700000809');
        $org = $this->createBusiness($owner);
        $staff = $this->person('0700000810');
        $this->inviteAndAccept($owner, $org['id'], $staff, 'delivery_staff');
        $ownerMembership = Membership::where('user_id', $owner->id)->value('id');

        $this->postJson("/api/v1/organizations/{$org['id']}/members", ['phone' => '0700000811', 'org_role' => 'manager'], $this->as($staff, true))
            ->assertForbidden()->assertJsonPath('error.code', 'auth.forbidden');
        $this->patchJson("/api/v1/memberships/{$ownerMembership}", ['org_role' => 'manager'], $this->as($staff))
            ->assertForbidden();
    }

    public function test_last_owner_cannot_leave_but_member_can(): void
    {
        $owner = $this->person('0700000812');
        $org = $this->createBusiness($owner);
        $staff = $this->person('0700000813');
        $staffMembership = $this->inviteAndAccept($owner, $org['id'], $staff, 'supervisor');
        $ownerMembership = Membership::where('user_id', $owner->id)->value('id');

        $this->deleteJson("/api/v1/memberships/{$ownerMembership}", [], $this->as($owner))
            ->assertStatus(409)->assertJsonPath('error.code', 'membership.last_owner');
        $this->deleteJson("/api/v1/memberships/{$staffMembership}", [], $this->as($staff))->assertNoContent();
        $this->getJson("/api/v1/organizations/{$org['id']}", $this->as($staff))->assertNotFound();
    }

    public function test_outsider_cannot_touch_memberships(): void
    {
        $owner = $this->person('0700000814');
        $org = $this->createBusiness($owner);
        $ownerMembership = Membership::where('user_id', $owner->id)->value('id');
        $outsider = $this->as($this->person('0700000815'));

        $this->patchJson("/api/v1/memberships/{$ownerMembership}", ['org_role' => 'manager'], $outsider)->assertNotFound();
        $this->deleteJson("/api/v1/memberships/{$ownerMembership}", [], $outsider)->assertNotFound();
        $this->postJson("/api/v1/memberships/{$ownerMembership}/accept", [], $outsider)->assertNotFound();
    }

    public function test_role_activation_over_the_api(): void
    {
        $user = $this->person('0700000816');
        $actorId = $user->personalActor->id;

        $this->postJson("/api/v1/actors/{$actorId}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($user, true))
            ->assertCreated()->assertJson(['role' => 'SERVICE_PROVIDER', 'status' => 'pending_verification']);
        $this->postJson("/api/v1/actors/{$actorId}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($user, true))
            ->assertOk()->assertJson(['status' => 'pending_verification']);
        $this->postJson("/api/v1/actors/{$actorId}/roles", ['role' => 'SUPERHERO'], $this->as($user, true))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation.failed');
    }

    public function test_cannot_add_roles_to_someone_elses_profile(): void
    {
        $alice = $this->person('0700000817');
        $bob = $this->person('0700000818');

        $this->postJson("/api/v1/actors/{$alice->personalActor->id}/roles", ['role' => 'SERVICE_PROVIDER'], $this->as($bob, true))
            ->assertNotFound()->assertJsonPath('error.code', 'actor.not_found');
        $this->assertSame(1, DB::table('actor_roles')->where('actor_id', $alice->personalActor->id)->count());
    }

    public function test_suspended_account_cannot_create_a_business(): void
    {
        $user = $this->person('0700000819');
        $user->update(['status' => 'suspended']);

        $this->postJson('/api/v1/organizations', ['legal_name' => 'Blocked Co', 'business_type' => 'other'], $this->as($user, true))
            ->assertForbidden()->assertJsonPath('error.code', 'account.suspended');
    }

    public function test_validation_messages_follow_the_language(): void
    {
        $user = $this->person('0700000820');

        $si = $this->postJson('/api/v1/organizations', [], $this->as($user, true) + ['Accept-Language' => 'si'])->json('error.message');
        $this->assertSame(__('errors.validation.failed', [], 'si'), $si);
    }
}
