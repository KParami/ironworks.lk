<?php

namespace App\Domain\Staff\Services;

use App\Domain\Staff\Models\StaffUser;
use App\Support\Security\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Staff password check (first factor). The result never says which part was wrong:
 * unknown email, wrong password, locked or inactive account all look the same (T-22).
 */
class StaffAuthService
{
    private static ?string $dummyHash = null;

    /** @return StaffUser|null the staff member when the password is right and the account may sign in */
    public function checkPassword(string $email, string $password, string $ip): ?StaffUser
    {
        $email = mb_strtolower(trim($email));
        $throttleKey = 'staff-login:'.Secrets::keyedHash('staff-login', $email.'|'.$ip);
        $perMinute = (int) config('ironworks.staff.per_ip_email_per_minute');
        if (RateLimiter::tooManyAttempts($throttleKey, $perMinute)) {
            return null;
        }
        RateLimiter::hit($throttleKey, 60);

        /** @var StaffUser|null $staff */
        $staff = StaffUser::query()->where('email', $email)->first();
        $ok = Hash::check($password, $staff?->password ?? self::dummyHash());

        if ($staff === null) {
            return null;
        }

        return DB::transaction(function () use ($staff, $ok) {
            /** @var StaffUser $locked */
            $locked = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
            if ($locked->isLocked() || ! $locked->isActive()) {
                return null;
            }
            if (! $ok) {
                $failed = $locked->failed_logins + 1;
                $update = ['failed_logins' => $failed];
                if ($failed >= (int) config('ironworks.staff.max_failed_logins')) {
                    $update = ['failed_logins' => 0, 'locked_until' => now()->addMinutes((int) config('ironworks.staff.lock_minutes'))];
                    Log::warning('staff.account_locked', ['staff_id' => $locked->id]);
                }
                $locked->forceFill($update)->save();

                return null;
            }

            return $locked;
        });
    }

    /** Called only after the second factor succeeded. */
    public function recordSuccessfulLogin(StaffUser $staff): void
    {
        $staff->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        if ($staff->is_break_glass) {
            // Break-glass use is always alerted and reviewed afterwards (docs/runbooks/BREAK_GLASS.md).
            // Durable audit event + notification arrive with IW-015; until then a critical log line.
            Log::critical('staff.break_glass_login', ['staff_id' => $staff->id]);
        }
    }

    /** Wrong second-factor codes count towards the same lock as wrong passwords. */
    public function recordFailedSecondFactor(StaffUser $staff): void
    {
        DB::transaction(function () use ($staff) {
            /** @var StaffUser $locked */
            $locked = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
            $failed = $locked->failed_logins + 1;
            $update = ['failed_logins' => $failed];
            if ($failed >= (int) config('ironworks.staff.max_failed_logins')) {
                $update = ['failed_logins' => 0, 'locked_until' => now()->addMinutes((int) config('ironworks.staff.lock_minutes'))];
                Log::warning('staff.account_locked', ['staff_id' => $locked->id]);
            }
            $locked->forceFill($update)->save();
        });
    }

    /** Hash of a random value: an unknown email costs the same hashing time as a real one. */
    private static function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
