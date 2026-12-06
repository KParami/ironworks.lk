<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Support\Api\DomainException;
use Illuminate\Support\Collection;

/**
 * Decides whether a signed-in user may act as an actor, and what they may do (INT-01, SEC-02).
 * Deny by default. Used by the X-Actor-Id middleware and by every domain policy.
 */
class ActorAccess
{
    /** @return Collection<int, Actor> actors this user can currently switch to */
    public function actorsFor(User $user): Collection
    {
        $orgIds = Membership::where('user_id', $user->id)
            ->where('status', Membership::STATUS_ACTIVE)
            ->pluck('organization_id');

        return Actor::query()
            ->where('user_id', $user->id)
            ->orWhereIn('organization_id', $orgIds)
            ->orderBy('owner_type')
            ->get();
    }

    public function membershipFor(User $user, Actor $actor): ?Membership
    {
        if ($actor->owner_type !== OwnerType::Organization) {
            return null;
        }

        return Membership::where('user_id', $user->id)
            ->where('organization_id', $actor->organization_id)
            ->where('status', Membership::STATUS_ACTIVE)
            ->first();
    }

    public function canActAs(User $user, Actor $actor): bool
    {
        if ($actor->owner_type === OwnerType::Individual) {
            return $actor->user_id === $user->id;
        }

        return $this->membershipFor($user, $actor) !== null;
    }

    public function can(User $user, Actor $actor, OrgAbility $ability): bool
    {
        if ($actor->owner_type === OwnerType::Individual) {
            return $actor->user_id === $user->id;
        }

        $membership = $this->membershipFor($user, $actor);

        return $membership !== null && in_array($ability, OrgAbility::forRole($membership->org_role), true);
    }

    /**
     * Throws the right error for a mutation (FR-ID-08: suspended accounts and actors keep read
     * access to existing obligations, support and appeals, but cannot start new actions).
     */
    public function authorize(User $user, Actor $actor, OrgAbility $ability, bool $mutating = true): void
    {
        if (! $this->canActAs($user, $actor)) {
            throw new DomainException('actor.not_member', 403);
        }
        if ($mutating && ! $user->isActive()) {
            throw new DomainException($user->inactiveErrorCode(), 403);
        }
        if ($mutating && $actor->isSuspended()) {
            throw new DomainException('actor.suspended', 403);
        }
        if (! $this->can($user, $actor, $ability)) {
            throw new DomainException('auth.forbidden', 403);
        }
    }
}
