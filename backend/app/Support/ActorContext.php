<?php

namespace App\Support;

use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\User;

/** The authenticated user plus the actor they are acting as for this request (INT-01). */
final class ActorContext
{
    public function __construct(
        public readonly User $user,
        public readonly Actor $actor,
        public readonly ?Membership $membership,
    ) {}
}
