<?php

namespace App\Domain\Staff\Services;

use App\Domain\Staff\Models\StaffRecoveryCode;
use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Support\Totp;
use App\Support\Security\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff MFA: TOTP enrolment, verification with replay protection, one-time recovery codes.
 * Every check is server-side; the secret never leaves the server after enrolment (ADR-015).
 */
class MfaService
{
    /** Enrolment allowed only before the deadline set when the account was created/re-issued. */
    public function canEnrol(StaffUser $staff): bool
    {
        return ! $staff->hasMfa() && $staff->mfa_enrol_by !== null && $staff->mfa_enrol_by->isFuture();
    }

    /** Returns the pending (unconfirmed) secret, creating one if needed. */
    public function pendingSecret(StaffUser $staff): string
    {
        if ($staff->mfa_secret === null) {
            $staff->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => null, 'mfa_last_step' => null])->save();
        }

        return (string) $staff->mfa_secret;
    }

    /**
     * Confirms enrolment with a first valid code. Returns the plain recovery codes (shown once) or null.
     *
     * @return list<string>|null
     */
    public function confirmEnrolment(StaffUser $staff, string $code): ?array
    {
        if (! $this->canEnrol($staff) || $staff->mfa_secret === null) {
            return null;
        }

        return DB::transaction(function () use ($staff, $code) {
            if (! $this->acceptCode($staff, $code)) {
                return null;
            }
            $staff->forceFill(['mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

            return $this->replaceRecoveryCodes($staff);
        });
    }

    /** A current TOTP code, each 30-second step usable once (row lock prevents a parallel replay). */
    public function verifyCode(StaffUser $staff, string $code): bool
    {
        if (! $staff->hasMfa()) {
            return false;
        }

        return DB::transaction(fn () => $this->acceptCode($staff, $code));
    }

    /** One-time recovery code (format xxxx-xxxx-xxxx). */
    public function useRecoveryCode(StaffUser $staff, string $code): bool
    {
        if (! $staff->hasMfa()) {
            return false;
        }
        $hash = $this->hashRecovery($staff, $code);

        return StaffRecoveryCode::query()
            ->where('staff_user_id', $staff->id)
            ->where('code_hash', $hash)
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    /** @return list<string> plain codes, shown to the staff member once */
    public function replaceRecoveryCodes(StaffUser $staff): array
    {
        $codes = [];
        for ($i = 0; $i < (int) config('ironworks.staff.recovery_codes'); $i++) {
            $codes[] = implode('-', str_split(strtolower(Str::random(12)), 4));
        }
        DB::transaction(function () use ($staff, $codes) {
            StaffRecoveryCode::query()->where('staff_user_id', $staff->id)->delete();
            foreach ($codes as $code) {
                StaffRecoveryCode::query()->create(['staff_user_id' => $staff->id, 'code_hash' => $this->hashRecovery($staff, $code)]);
            }
        });

        return $codes;
    }

    public function unusedRecoveryCodes(StaffUser $staff): int
    {
        return StaffRecoveryCode::query()->where('staff_user_id', $staff->id)->whereNull('used_at')->count();
    }

    private function acceptCode(StaffUser $staff, string $code): bool
    {
        /** @var StaffUser $locked */
        $locked = StaffUser::query()->lockForUpdate()->findOrFail($staff->id);
        $step = Totp::match((string) $locked->mfa_secret, $code, now()->getTimestamp(), (int) config('ironworks.staff.totp_window'));
        if ($step === null || ($locked->mfa_last_step !== null && $step <= $locked->mfa_last_step)) {
            return false;
        }
        $locked->forceFill(['mfa_last_step' => $step])->save();
        $staff->setRawAttributes($locked->getAttributes(), true);

        return true;
    }

    private function hashRecovery(StaffUser $staff, string $code): string
    {
        return Secrets::keyedHash('staff-recovery:'.$staff->id, strtolower(trim($code)));
    }
}
