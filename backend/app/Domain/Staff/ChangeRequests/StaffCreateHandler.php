<?php

namespace App\Domain\Staff\ChangeRequests;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Staff\Models\StaffChangeRequest;
use App\Domain\Staff\Models\StaffRoleAssignment;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffPermission;
use App\Domain\Staff\Support\StaffRole;
use App\Support\Api\DomainException;
use Illuminate\Support\Str;

/**
 * Add a staff member with roles from the admin console (IW-138, owner 2026-12-20). Adding someone with roles is a
 * privilege change, so it is a proposal another security admin approves (same rule as role changes, CFG3-04/05).
 * No password travels in the proposal: the account gets a random one nobody knows, and a one-time set-up link
 * (StaffInviteService) lets the new person choose their own and then enrol MFA at first sign-in.
 */
class StaffCreateHandler implements ChangeHandler
{
    public function kind(): string
    {
        return 'staff.create';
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
        $email = mb_strtolower(trim((string) ($payload['email'] ?? '')));
        $name = trim((string) ($payload['name'] ?? ''));
        $roles = array_values(array_unique(array_filter(array_map(fn ($r) => StaffRole::tryFrom((string) $r)?->value, (array) ($payload['roles'] ?? [])))));
        if ($name === '' || mb_strlen($name) > 120 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190 || $roles === []) {
            throw new DomainException('staff_change.invalid', 422);
        }
        // Only a super admin may propose another super admin.
        if (in_array(StaffRole::SuperAdmin->value, $roles, true) && ! in_array(StaffRole::SuperAdmin->value, $maker->roles(), true)) {
            throw new DomainException('staff_change.not_allowed', 403);
        }
        if (StaffUser::query()->where('email', $email)->exists() || $this->pendingFor($email)) {
            throw new DomainException('staff.email_taken', 422);
        }

        return [['email' => $email, 'name' => $name, 'roles' => $roles], null];
    }

    public function apply(StaffChangeRequest $request, StaffUser $checker): void
    {
        $p = $request->payload;
        if (StaffUser::query()->where('email', $p['email'])->lockForUpdate()->exists()) {
            throw new DomainException('staff.email_taken', 422);
        }
        $staff = new StaffUser(['email' => $p['email'], 'name' => $p['name'], 'password' => Str::password(48)]);
        $staff->forceFill(['status' => StaffUser::STATUS_ACTIVE, 'is_break_glass' => false,
            'mfa_enrol_by' => now()->addDays((int) config('ironworks.staff.mfa_enrol_days'))])->save();
        foreach ($p['roles'] as $role) {
            StaffRoleAssignment::query()->create(['staff_user_id' => $staff->id, 'role' => $role, 'granted_by_staff_id' => $request->maker_staff_id]);
        }
        app(AuditLog::class)->record('staff.created', $checker, $staff, ['roles' => $p['roles'], 'via' => 'admin_console', 'change_request' => $request->id]);
    }

    public function closed(StaffChangeRequest $request, string $newState): void {}

    public function describe(StaffChangeRequest $request): string
    {
        $p = $request->payload;

        return __('admin.st_add_desc', ['name' => $p['name'] ?? '?', 'email' => $p['email'] ?? '?',
            'roles' => implode(', ', array_map(fn ($r) => __('admin.roles.'.$r), $p['roles'] ?? []))]);
    }

    public function detailUrl(StaffChangeRequest $request): ?string
    {
        $id = StaffUser::query()->where('email', $request->payload['email'] ?? '')->value('id');

        return $id ? route('admin.staff.show', $id) : route('admin.staff.index');
    }

    private function pendingFor(string $email): bool
    {
        return StaffChangeRequest::query()->where('kind', $this->kind())->where('state', StaffChangeRequest::PENDING)
            ->get()->contains(fn ($r) => ($r->payload['email'] ?? null) === $email);
    }
}
