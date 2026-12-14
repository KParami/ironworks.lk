<?php

namespace App\Domain\Notifications\Support;

use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\OwnerType;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\ActorAccess;
use Illuminate\Support\Collection;

/** People who may see a profile's notifications: the person, or a business's active members allowed to view activity. Active accounts only. */
final class NotificationRecipients
{
    /** @return Collection<int, User> */
    public static function users(Actor $actor): Collection
    {
        $access = app(ActorAccess::class);
        if ($actor->owner_type === OwnerType::Individual) {
            $users = User::query()->whereKey($actor->user_id)->get();
        } else {
            $ids = Membership::query()->where('organization_id', $actor->organization_id)->where('status', Membership::STATUS_ACTIVE)->pluck('user_id');
            $users = User::query()->whereIn('id', $ids)->get()->filter(fn (User $u) => $access->can($u, $actor, OrgAbility::ViewActivity));
        }

        return $users->filter(fn (User $u) => $u->isActive())->values();
    }
}
