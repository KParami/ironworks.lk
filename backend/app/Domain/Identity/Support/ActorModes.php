<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;

/**
 * Customer / Service Provider modes of one profile (ADR-017). Derived from roles only:
 * the app uses it to decide what to show; the server still checks the role on every request.
 */
final class ActorModes
{
    public const NONE = 'none';

    public const PENDING = 'pending_verification';

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    public static function providerStatus(Actor $actor): string
    {
        $statuses = $actor->roles->filter(fn (ActorRole $r) => $r->role->isProviderFamily())->pluck('status')->all();

        return match (true) {
            in_array(ActorRole::STATUS_ACTIVE, $statuses, true) => self::ACTIVE,
            in_array(ActorRole::STATUS_PENDING_VERIFICATION, $statuses, true) => self::PENDING,
            in_array(ActorRole::STATUS_SUSPENDED, $statuses, true) => self::SUSPENDED,
            default => self::NONE,
        };
    }

    /** @return list<string> */
    public static function available(Actor $actor): array
    {
        $modes = [];
        if ($actor->roles->contains(fn (ActorRole $r) => $r->role->value === 'CUSTOMER' && $r->status === ActorRole::STATUS_ACTIVE)) {
            $modes[] = 'customer';
        }
        if (in_array(self::providerStatus($actor), [self::ACTIVE, self::PENDING], true)) {
            $modes[] = 'provider';
        }

        return $modes;
    }
}
