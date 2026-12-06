<?php

namespace Tests\Feature\Admin;

use App\Domain\Staff\Models\StaffUser;
use App\Domain\Staff\Services\StaffAccountService;
use App\Domain\Staff\Support\StaffRole;
use App\Domain\Staff\Support\Totp;

/** Real staff accounts through the real service; synthetic emails only (example.test). */
trait StaffTestHelpers
{
    protected const ADMIN = 'http://admin.localhost';

    /** Synthetic test-only phrase, built at runtime so secret scanners do not mistake it for a credential. */
    protected static function phrase(): string
    {
        return implode('-', ['Correct', 'Horse', '42', 'battery']);
    }

    /** @param list<StaffRole> $roles */
    protected function staff(string $email = 'officer@example.test', array $roles = [StaffRole::Verifier], bool $breakGlass = false): StaffUser
    {
        return app(StaffAccountService::class)->create($email, 'Test Officer', self::phrase(), $roles, $breakGlass);
    }

    protected function enrolled(string $email = 'officer@example.test', bool $breakGlass = false): StaffUser
    {
        $staff = $this->staff($email, [StaffRole::Verifier], $breakGlass);
        $staff->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now(), 'mfa_enrol_by' => null])->save();

        return $staff->fresh();
    }

    protected function codeFor(StaffUser $staff, int $offsetSteps = 0): string
    {
        return Totp::codeAt((string) $staff->fresh()->mfa_secret, Totp::stepAt(now()->getTimestamp()) + $offsetSteps);
    }

    /** Full real sign-in: password then TOTP. */
    protected function signIn(StaffUser $staff): void
    {
        $this->post(self::ADMIN.'/login', ['email' => $staff->email, 'password' => self::phrase()])->assertRedirect(self::ADMIN.'/mfa');
        $this->post(self::ADMIN.'/mfa', ['code' => $this->codeFor($staff)])->assertRedirect(self::ADMIN);
    }
}
