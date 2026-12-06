<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use App\Support\Api\DomainException;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** FR-ID-02, FR-ID-04, QA-01: business accounts, members, last-owner rule, cross-business access. */
class OrganizationMembershipTest extends TestCase
{
    use RefreshDatabase;

    private MembershipService $members;

    private ActorAccess $access;

    protected function setUp(): void
    {
        parent::setUp();
        $this->members = app(MembershipService::class);
        $this->access = app(ActorAccess::class);
    }

    private function org(User $owner): Organization
    {
        return app(OrganizationService::class)->create($owner, [
            'legal_name' => 'Test Steel (Pvt) Ltd', 'business_type' => 'private_company', 'br_number' => 'PV-TEST-0001',
        ]);
    }

    private function member(Organization $org, User $owner, OrgRole $role): User
    {
        $user = User::factory()->create();
        $m = $this->members->invite($owner, $org, $user, $role);
        $this->members->accept($user, $m);

        return $user;
    }

    private function assertDomainError(string $code, Closure $fn): void
    {
        try {
            $fn();
            $this->fail("Expected {$code}");
        } catch (DomainException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_creator_becomes_owner_and_business_gets_its_own_actor(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);

        $m = Membership::where('organization_id', $org->id)->sole();
        $this->assertSame(OrgRole::Owner, $m->org_role);
        $this->assertTrue($m->isActive());
        $this->assertTrue($org->actor->hasActiveRole(Role::Customer));
        $this->assertTrue($this->access->canActAs($owner, $org->actor));
    }

    public function test_br_number_is_encrypted_and_hidden(): void
    {
        $org = $this->org(User::factory()->create());

        $this->assertStringNotContainsString('PV-TEST-0001', (string) DB::table('organizations')->where('id', $org->id)->value('br_number'));
        $this->assertArrayNotHasKey('br_number', $org->toArray());
        $this->assertSame('PV-TEST-0001', $org->fresh()->br_number);
    }

    public function test_invited_member_gets_access_only_after_accepting(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $staff = User::factory()->create();

        $m = $this->members->invite($owner, $org, $staff, OrgRole::QuotationStaff);
        $this->assertFalse($this->access->canActAs($staff, $org->actor));

        $this->members->accept($staff, $m);
        $this->assertTrue($this->access->canActAs($staff, $org->actor));
    }

    public function test_someone_else_cannot_accept_an_invitation(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $m = $this->members->invite($owner, $org, User::factory()->create(), OrgRole::Manager);

        $this->assertDomainError('not_found', fn () => $this->members->accept(User::factory()->create(), $m));
    }

    public function test_staff_permissions_follow_their_role(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $quoter = $this->member($org, $owner, OrgRole::QuotationStaff);
        $manager = $this->member($org, $owner, OrgRole::Manager);

        // quotation staff cannot invite anyone
        $this->assertDomainError('auth.forbidden', fn () => $this->members->invite($quoter, $org, User::factory()->create(), OrgRole::DeliveryStaff));
        // manager can invite staff but cannot create owners
        $this->members->invite($manager, $org, User::factory()->create(), OrgRole::DeliveryStaff);
        $this->assertDomainError('auth.forbidden', fn () => $this->members->invite($manager, $org, User::factory()->create(), OrgRole::Owner));
    }

    public function test_outsider_cannot_act_for_or_manage_another_business(): void
    {
        $orgA = $this->org(User::factory()->create());
        $ownerB = User::factory()->create();
        $this->org($ownerB);

        $this->assertFalse($this->access->canActAs($ownerB, $orgA->actor));
        $this->assertDomainError('actor.not_member', fn () => $this->members->invite($ownerB, $orgA, User::factory()->create(), OrgRole::Manager));
    }

    public function test_last_owner_cannot_be_removed_demoted_or_leave(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $m = Membership::where('user_id', $owner->id)->sole();

        $this->assertDomainError('membership.last_owner', fn () => $this->members->revoke($owner, $m));
        $this->assertDomainError('membership.last_owner', fn () => $this->members->changeRole($owner, $m, OrgRole::Manager));
        $this->assertTrue($m->fresh()->isActive());
    }

    public function test_owner_can_leave_after_adding_another_owner(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $this->member($org, $owner, OrgRole::Owner);

        $this->members->revoke($owner, Membership::where('user_id', $owner->id)->sole());

        $this->assertFalse($this->access->canActAs($owner, $org->actor));
    }

    public function test_revoked_member_loses_access_and_can_be_reinvited(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $staff = $this->member($org, $owner, OrgRole::Supervisor);
        $m = Membership::where('user_id', $staff->id)->sole();

        $this->members->revoke($owner, $m);
        $this->assertFalse($this->access->canActAs($staff, $org->actor));

        $again = $this->members->invite($owner, $org, $staff, OrgRole::Supervisor);
        $this->assertSame($m->id, $again->id);
        $this->assertSame(Membership::STATUS_INVITED, $again->status);
    }

    public function test_duplicate_invitation_is_rejected(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $invitee = User::factory()->create();
        $this->members->invite($owner, $org, $invitee, OrgRole::Manager);

        $this->assertDomainError('membership.already_exists', fn () => $this->members->invite($owner, $org, $invitee, OrgRole::Manager));
    }

    public function test_suspended_owner_cannot_make_changes(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $owner->update(['status' => User::STATUS_SUSPENDED]);

        $this->assertDomainError('account.suspended', fn () => $this->members->invite($owner, $org, User::factory()->create(), OrgRole::Manager));
    }
}
