<?php

namespace App\Domain\Identity\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OrgRole;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Organization;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PhoneHasher;
use App\Domain\Identity\Support\PhoneNumber;
use App\Support\Api\DomainException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Business members: invite, accept, change role, revoke (FR-ID-04).
 * A business can never be left without an active owner. Owner changes lock the organization's
 * membership rows so two simultaneous changes cannot both remove the last owners.
 */
class MembershipService
{
    public const INVITES_PER_DAY = 30;

    public function __construct(private readonly ActorAccess $access, private readonly AuditLog $audit) {}

    public function invite(User $by, Organization $org, User $invitee, OrgRole $role): Membership
    {
        $this->authorizeManage($by, $org, $role);

        return DB::transaction(function () use ($by, $org, $invitee, $role) {
            $existing = Membership::where('user_id', $invitee->id)->where('organization_id', $org->id)->lockForUpdate()->first();
            if ($existing !== null && $existing->status !== Membership::STATUS_REVOKED) {
                throw new DomainException('membership.already_exists', 409);
            }

            $attributes = [
                'org_role' => $role,
                'status' => Membership::STATUS_INVITED,
                'invited_by_user_id' => $by->id,
                'accepted_at' => null,
                'revoked_at' => null,
            ];

            if ($existing !== null) {
                $existing->update($attributes);
                $membership = $existing;
            } else {
                $membership = Membership::create(['user_id' => $invitee->id, 'organization_id' => $org->id] + $attributes);
            }
            $this->audit->record('membership.invited', $by, $membership, ['organization_id' => $org->id, 'role' => $role->value]);

            return $membership;
        });
    }

    /**
     * Invite by mobile number without revealing whether the number has an account, and without
     * creating accounts for people who never signed up (privacy). Returns the invitation or null.
     */
    public function inviteByPhone(User $by, Organization $org, string $rawPhone, OrgRole $role): ?Membership
    {
        $this->authorizeManage($by, $org, $role);
        $e164 = PhoneNumber::normalize($rawPhone);

        // Limits probing numbers through invitations (SEC-06).
        $key = 'invite-org:'.$org->id;
        if (RateLimiter::tooManyAttempts($key, self::INVITES_PER_DAY)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 86400);

        $invitee = User::where('phone_hash', PhoneHasher::hash($e164))->first();
        if ($invitee === null || $invitee->id === $by->id) {
            return null;
        }

        try {
            return $this->invite($by, $org, $invitee, $role);
        } catch (DomainException $e) {
            if ($e->errorCode === 'membership.already_exists') {
                return null; // same answer as "invited" — nothing new to do
            }
            throw $e;
        }
    }

    public function accept(User $user, Membership $membership): Membership
    {
        if ($membership->user_id !== $user->id) {
            throw new DomainException('not_found', 404); // never reveal other people's invitations
        }
        if ($membership->status !== Membership::STATUS_INVITED) {
            throw new DomainException('membership.not_invited', 409);
        }
        if (! $user->isActive()) {
            throw new DomainException($user->inactiveErrorCode(), 403);
        }

        DB::transaction(function () use ($user, $membership) {
            $membership->update(['status' => Membership::STATUS_ACTIVE, 'accepted_at' => now()]);
            $this->audit->record('membership.accepted', $user, $membership, ['organization_id' => $membership->organization_id]);
        });

        return $membership;
    }

    public function changeRole(User $by, Membership $membership, OrgRole $newRole): Membership
    {
        $org = $membership->organization;
        $this->authorizeManage($by, $org, $newRole, $membership->org_role);

        return DB::transaction(function () use ($by, $membership, $newRole) {
            $this->lockOrganization($membership->organization_id);
            $membership->refresh();

            if ($membership->org_role === OrgRole::Owner && $newRole !== OrgRole::Owner) {
                $this->assertAnotherActiveOwner($membership);
            }
            $from = $membership->org_role;
            $membership->update(['org_role' => $newRole]);
            $this->audit->record('membership.role_changed', $by, $membership, ['organization_id' => $membership->organization_id, 'from' => $from->value, 'to' => $newRole->value]);

            return $membership;
        });
    }

    /** Revoke a member, or leave the business yourself. */
    public function revoke(User $by, Membership $membership): Membership
    {
        $leavingSelf = $membership->user_id === $by->id;
        if (! $leavingSelf) {
            $this->authorizeManage($by, $membership->organization, $membership->org_role);
        }

        return DB::transaction(function () use ($by, $membership, $leavingSelf) {
            $this->lockOrganization($membership->organization_id);
            $membership->refresh();

            if ($membership->status === Membership::STATUS_REVOKED) {
                return $membership;
            }
            if ($membership->org_role === OrgRole::Owner && $membership->status === Membership::STATUS_ACTIVE) {
                $this->assertAnotherActiveOwner($membership);
            }
            $membership->update(['status' => Membership::STATUS_REVOKED, 'revoked_at' => now()]);
            $this->audit->record($leavingSelf ? 'membership.left' : 'membership.revoked', $by, $membership, ['organization_id' => $membership->organization_id]);

            return $membership;
        });
    }

    private function authorizeManage(User $by, Organization $org, OrgRole ...$rolesTouched): void
    {
        $actor = $org->actor;
        $ability = in_array(OrgRole::Owner, $rolesTouched, true) ? OrgAbility::ManageOwners : OrgAbility::ManageMembers;
        $this->access->authorize($by, $actor, $ability);
    }

    private function lockOrganization(string $organizationId): void
    {
        // Lock every membership row of this organization for the rest of the transaction.
        Membership::where('organization_id', $organizationId)->lockForUpdate()->get(['id']);
    }

    private function assertAnotherActiveOwner(Membership $membership): void
    {
        $others = Membership::where('organization_id', $membership->organization_id)
            ->where('org_role', OrgRole::Owner->value)
            ->where('status', Membership::STATUS_ACTIVE)
            ->where('id', '!=', $membership->id)
            ->count();

        if ($others === 0) {
            throw new DomainException('membership.last_owner', 409);
        }
    }
}
