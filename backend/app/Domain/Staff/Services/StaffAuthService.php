<?php

namespace App\Domain\Staff\Services;

use App\Domain\Audit\Services\AuditLog;
use App\Domain\Audit\Services\SecurityAlerts;
use App\Domain\Staff\Models\StaffUser;
use App\Support\Security\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Staff password check (first factor). The result never says which part was wrong:
 * unknown email, wrong password, locked or inactive account all look the same (T-22).
 * Every outcome is written to the audit trail (SEC-07); the email itself is not.
 */
class StaffAuthService
{
    private static ?string $dummyHash = null;

    public function __construct(private readonly AuditLog $audit, private readonly SecurityAlerts $alerts) {}

    /** @return StaffUser|null the staff member when the password is right and the account may sign in */
    public function checkPassword(string $email, string $password, string $ip): ?StaffUser
    {
        $email = mb_strtolower(trim($email));
        $throttleKey = 'staff-login:'.Secrets::keyedHash('staff-login', $email.'|'.$ip);
        $perMinute = (int) config('ironworks.staff.per_ip_email_per_minute');
        if (RateLimiter::tooManyAttempts($throttleKey, $perMinute)) {
            Log::warning('staff.login_throttled'); // not audited: an attacker could flood the trail

            return null;
        }
        RateLimiter::hit($throttleKey, 60);

        /** @var StaffUser|null $staff */
        $staff = StaffUser::query()->where('email', $email)->first();
        $ok = Hash::check($password, $staff?->password ?? self::dummyHash());

        if ($staff === null) {
            $this->audit->record('staff.login_failed', null, null, ['reason' => 'unknown_account']);

            return null;
        }

        return DB::transaction(function () use ($staff, $ok) {
            /** @var StaffUser $locked */
            $locked = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
            if ($locked->isLocked() || ! $locked->isActive()) {
                $this->audit->record('staff.login_failed', null, $locked, ['reason' => $locked->isLocked() ? 'locked' : 'status_'.$locked->status]);

                return null;
            }
            if (! $ok) {
                $this->countFailure($locked, 'wrong_password');

                return null;
            }

            return $locked;
        });
    }

    /** Called only after the second factor succeeded. */
    public function recordSuccessfulLogin(StaffUser $staff, string $method): void
    {
        $staff->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        $this->audit->record('staff.login_succeeded', $staff, $staff, ['second_factor' => $method, 'break_glass' => $staff->is_break_glass]);
        if ($staff->is_break_glass) {
            // Break-glass use is always alerted and reviewed afterwards (docs/runbooks/BREAK_GLASS.md).
            $this->alerts->raise('break_glass_login', ['staff_id' => $staff->id]);
        }
    }

    /** Wrong second-factor codes count towards the same lock as wrong passwords. */
    public function recordFailedSecondFactor(StaffUser $staff, string $where): void
    {
        DB::transaction(function () use ($staff, $where) {
            /** @var StaffUser $locked */
            $locked = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
            $this->countFailure($locked, 'wrong_code_'.$where);
        });
    }

    private function countFailure(StaffUser $locked, string $reason): void
    {
        $failed = $locked->failed_logins + 1;
        $update = ['failed_logins' => $failed];
        $this->audit->record('staff.login_failed', null, $locked, ['reason' => $reason]);
        if ($failed >= (int) config('ironworks.staff.max_failed_logins')) {
            $update = ['failed_logins' => 0, 'locked_until' => now()->addMinutes((int) config('ironworks.staff.lock_minutes'))];
            $this->audit->record('staff.account_locked', null, $locked, ['minutes' => (int) config('ironworks.staff.lock_minutes')]);
        }
        $locked->forceFill($update)->save();
    }

    /** Hash of a random value: an unknown email costs the same hashing time as a real one. */
    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
