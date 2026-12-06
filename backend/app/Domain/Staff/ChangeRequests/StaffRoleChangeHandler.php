<?php

namespace App\Domain\Staff\ChangeRequests;

use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffRoleAssignment;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Staff\Support\StaffRole;
use App\Support\Api\DomainException;

/** Grant or revoke a staff role (privilege change: always two people, CFG3-04/05). */
class StaffRoleChangeHandler implements ChangeHandler
{
    public function kind(): string
    {
        return 'staff.role_change';
    }

    public function proposePermission(): StaffPermission
    {
        return StaffPermission::StaffRolesPropose;
    }

    public function approvePermission(): StaffPermission
    {
        return StaffPermission::StaffRolesApprove;
    }

    public function prepare(StaffUser $maker, array $payload): array
    {
        $action = $payload['action'] ?? null;
        $role = StaffRole::tryFrom((string) ($payload['role'] ?? ''));
        $target = StaffUser::query()->find((string) ($payload['staff_id'] ?? ''));
        if (! in_array($action, ['grant', 'revoke'], true) || $role === null || $target === null) {
            throw new DomainException('staff_change.invalid', 422);
        }
        if ($target->id === $maker->id) {
            throw new DomainException('staff_change.self', 403); // nobody changes their own privileges
        }
        $has = in_array($role->value, $target->roles(), true);
        if (($action === 'grant' && $has) || ($action === 'revoke' && ! $has)) {
            throw new DomainException('staff_change.no_effect', 409);
        }

        return [['action' => $action, 'role' => $role->value, 'staff_id' => $target->id], $target->id];
    }

    public function apply(StaffChangeRequest $request, StaffUser $checker): void
    {
        $p = $request->payload;
        $target = StaffUser::query()->lockForUpdate()->find($p['staff_id']);
        if ($target === null) {
            throw new DomainException('staff_change.invalid', 422);
        }
        $existing = StaffRoleAssignment::query()->where('staff_user_id', $target->id)->where('role', $p['role'])->first();
        if ($p['action'] === 'grant') {
            if ($existing !== null) {
                throw new DomainException('staff_change.no_effect', 409);
            }
            StaffRoleAssignment::query()->create(['staff_user_id' => $target->id, 'role' => $p['role'], 'granted_by_staff_id' => $request->maker_staff_id]);

            return;
        }
        if ($existing === null) {
            throw new DomainException('staff_change.no_effect', 409);
        }
        $existing->delete();
    }

    public function closed(StaffChangeRequest $request, string $newState): void {}

    public function describe(StaffChangeRequest $request): string
    {
        $p = $request->payload;
        $name = StaffUser::query()->find($p['staff_id'] ?? '')?->name ?? '?';

        return __('admin.change.'.$p['action'], ['role' => __('admin.roles.'.$p['role'])]).' → '.$name;
    }

    public function detailUrl(StaffChangeRequest $request): ?string
    {
        return route('admin.staff.show', $request->payload['staff_id']);
    }
}
