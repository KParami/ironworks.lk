<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccountService;
use App\Domain\Identity\Services\MembershipService;
use App\Domain\Identity\Services\OrganizationService;
use App\Domain\Identity\Services\RoleService;
use App\Support\Api\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** FR-ID-03, FR-ID-05: role activation without new login; provider roles need verification. */
class RoleActivationTest extends TestCase
{
    use RefreshDatabase;

    private RoleService $roles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->roles = app(RoleService::class);
    }

    public function test_provider_roles_start_pending_verification(): void
    {
        $user = app(AccountService::class)->findOrCreateByPhone('0700000201');
        $role = $this->roles->activate($user, $user->personalActor, Role::ServiceProvider);

        $this->assertSame(ActorRole::STATUS_PENDING_VERIFICATION, $role->status);
        $this->assertFalse($user->personalActor->hasActiveRole(Role::ServiceProvider));
    }

    public function test_worker_role_is_active_immediately_for_a_person_but_not_allowed_for_a_business(): void
    {
        $user = app(AccountService::class)->findOrCreateByPhone('0700000202');
        $this->assertSame(ActorRole::STATUS_ACTIVE, $this->roles->activate($user, $user->personalActor, Role::Worker)->status);

        $org = app(OrganizationService::class)->create($user, ['legal_name' => 'X', 'business_type' => 'other']);
        $this->expectExceptionObject(new DomainException('role.not_allowed_for_owner', 422));
        $this->roles->activate($user, $org->actor, Role::Worker);
    }

    public function test_activation_is_idempotent(): void
    {
        $user = app(AccountService::class)->findOrCreateByPhone('0700000203');
        $first = $this->roles->activate($user, $user->personalActor, Role::MaterialSupplier);
        $second = $this->roles->activate($user, $user->personalActor, Role::MaterialSupplier);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ActorRole::where('actor_id', $user->personalActor->id)->where('role', 'MATERIAL_SUPPLIER')->count());
    }

    public function test_suspended_role_cannot_be_reactivated_by_the_user(): void
    {
        $user = app(AccountService::class)->findOrCreateByPhone('0700000204');
        $role = $this->roles->activate($user, $user->personalActor, Role::ServiceProvider);
        $role->update(['status' => ActorRole::STATUS_SUSPENDED]);

        $this->expectExceptionObject(new DomainException('role.suspended', 409));
        $this->roles->activate($user, $user->personalActor, Role::ServiceProvider);
    }

    public function test_cannot_activate_roles_on_someone_elses_profile(): void
    {
        $alice = app(AccountService::class)->findOrCreateByPhone('0700000205');
        $bob = app(AccountService::class)->findOrCreateByPhone('0700000206');

        $this->expectExceptionObject(new DomainException('actor.not_member', 403));
        $this->roles->activate($bob, $alice->personalActor, Role::ServiceProvider);
    }

    public function test_only_owners_and_managers_activate_business_roles(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationService::class)->create($owner, ['legal_name' => 'Y', 'business_type' => 'other']);
        $members = app(MembershipService::class);
        $staff = User::factory()->create();
        $members->accept($staff, $members->invite($owner, $org, $staff, OrgRole::DeliveryStaff));

        $this->expectExceptionObject(new DomainException('auth.forbidden', 403));
        $this->roles->activate($staff, $org->actor, Role::ServiceProvider);
    }
}
