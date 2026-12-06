<?php

namespace App\Domain\Identity\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Identity\Enums\OrgAbility;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Actor;
use App\Domain\Identity\Models\ActorRole;
use App\Domain\Identity\Models\User;
use App\Support\Api\DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Activate marketplace roles on an actor without a new login (FR-ID-03, FR-ID-05).
 * Roles that serve the public start as "pending_verification"; only approval (IW-017) makes them active.
 * Idempotent: activating an existing role returns it unchanged.
 */
class RoleService
{
    public function __construct(private readonly ActorAccess $access, private readonly AuditLog $audit) {}

    public function activate(User $by, Actor $actor, Role $role): ActorRole
    {
        $this->access->authorize($by, $actor, OrgAbility::ActivateRoles);

        if (! $role->allowedFor($actor->owner_type)) {
            throw new DomainException('role.not_allowed_for_owner', 422);
        }

        $existing = ActorRole::where('actor_id', $actor->id)->where('role', $role->value)->first();
        if ($existing !== null) {
            return match ($existing->status) {
                ActorRole::STATUS_SUSPENDED => throw new DomainException('role.suspended', 409),
                ActorRole::STATUS_DEACTIVATED => $this->recorded($by, tap($existing)->update($this->initialState($role)), 'reactivated'),
                default => $existing,
            };
        }

        try {
            // Savepoint, so a lost race does not abort an outer transaction.
            return DB::transaction(fn () => $this->recorded($by, ActorRole::create(['actor_id' => $actor->id, 'role' => $role] + $this->initialState($role)), 'activated'));
        } catch (UniqueConstraintViolationException) {
            return ActorRole::where('actor_id', $actor->id)->where('role', $role->value)->firstOrFail();
        }
    }

    private function recorded(User $by, ActorRole $role, string $how): ActorRole
    {
        $this->audit->record('actor_role.'.$how, $by, $role, ['role' => $role->role->value ?? (string) $role->role, 'status' => $role->status]);

        return $role;
    }

    /** @return array{status:string, activated_at:mixed} */
    private function initialState(Role $role): array
    {
        return $role->requiresVerification()
            ? ['status' => ActorRole::STATUS_PENDING_VERIFICATION, 'activated_at' => null]
            : ['status' => ActorRole::STATUS_ACTIVE, 'activated_at' => now()];
    }
}
