<?php

namespace App\Domain\Staff\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Staff\Models\StaffRecoveryCode;
use App\Domain\Staff\Models\StaffRoleAssignment;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\StaffRole;
use App\Support\Api\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creating and re-issuing staff accounts. In R1 this runs only from the server command line
 * (`php artisan ironworks:staff-create`), never from a web form (break-glass runbook).
 * Staff role management in the console, with maker-checker, arrives in IW-020.
 */
class StaffAccountService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @param list<StaffRole> $roles */
    public function create(string $email, string $name, string $password, array $roles, bool $breakGlass = false): StaffUser
    {
        $email = mb_strtolower(trim($email));
        $this->validate($email, $name, $password);
        if (StaffUser::query()->where('email', $email)->exists()) {
            throw new DomainException('staff.email_taken', 422);
        }

        return DB::transaction(function () use ($email, $name, $password, $roles, $breakGlass) {
            $staff = new StaffUser(['email' => $email, 'name' => trim($name), 'password' => $password]);
            $staff->forceFill([
                'status' => StaffUser::STATUS_ACTIVE,
                'is_break_glass' => $breakGlass,
                'mfa_enrol_by' => now()->addDays((int) config('ironworks.staff.mfa_enrol_days')),
            ])->save();
            foreach (array_unique(array_map(fn (StaffRole $r) => $r->value, $roles)) as $role) {
                // Bootstrap grants come from the server operator, not from another staff account.
                StaffRoleAssignment::query()->create(['staff_user_id' => $staff->id, 'role' => $role, 'granted_by_staff_id' => null]);
            }
            $this->audit->record('staff.created', null, $staff, ['break_glass' => $breakGlass, 'roles' => array_map(fn (StaffRole $r) => $r->value, $roles), 'via' => 'server_cli']);

            return $staff;
        });
    }

    /** Lost phone: removes MFA so it must be enrolled again before the new deadline. Sessions end at next request. */
    public function reissueMfa(StaffUser $staff): void
    {
        DB::transaction(function () use ($staff) {
            $staff->forceFill([
                'mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_last_step' => null,
                'mfa_enrol_by' => now()->addDays((int) config('ironworks.staff.mfa_enrol_days')),
            ])->save();
            StaffRecoveryCode::query()->where('staff_user_id', $staff->id)->delete();
            $this->audit->record('staff.mfa_reissued', null, $staff, ['via' => 'server_cli']);
        });
    }

    public function unlock(StaffUser $staff): void
    {
        DB::transaction(function () use ($staff) {
            $staff->forceFill(['locked_until' => null, 'failed_logins' => 0])->save();
            $this->audit->record('staff.unlocked', null, $staff, ['via' => 'server_cli']);
        });
    }

    public function setStatus(StaffUser $staff, string $status): void
    {
        if (! in_array($status, [StaffUser::STATUS_ACTIVE, StaffUser::STATUS_SUSPENDED, StaffUser::STATUS_DISABLED], true)) {
            throw new DomainException('staff.invalid_status', 422);
        }
        DB::transaction(function () use ($staff, $status) {
            $from = $staff->status;
            $staff->forceFill(['status' => $status])->save();
            $this->audit->record('staff.status_changed', null, $staff, ['from' => $from, 'to' => $status, 'via' => 'server_cli']);
        });
    }

    private function validate(string $email, string $name, string $password): void
    {
        Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email:rfc', 'max:190'],
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'string', 'max:200', Password::min((int) config('ironworks.staff.min_password_length'))->letters()->mixedCase()->numbers()],
            ],
        )->validate();
    }
}
