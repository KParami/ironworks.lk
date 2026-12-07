<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\AuthSession;
use App\Domain\Identity\Models\Device;
use App\Domain\Identity\Models\OtpChallenge;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\PhoneHasher;
use App\Domain\Identity\Support\PhoneNumber;
use App\Domain\Identity\Support\TestNumbers;
use App\Infrastructure\Sms\SmsGateway;
use App\Infrastructure\Sms\SmsUnavailable;
use App\Support\Api\DomainException;
use App\Support\Security\Secrets;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * One-time sign-in codes (FR-ID-01, SEC-01, SEC-06, SAFE3-01).
 *
 * - Codes: 6 random digits, stored only as a keyed hash bound to the challenge, valid 5 minutes,
 *   single use, 5 attempts. Never logged.
 * - Abuse limits: per-number cooldown and hourly count, per-network-address hourly count, daily SMS cap.
 * - Same response whether or not an account exists (anti-enumeration).
 * - Mock mode (environments local/testing only): reserved test numbers only, fixed code from
 *   IRONWORKS_TEST_OTP, never an SMS. Staging/production: real numbers, real provider,
 *   reserved numbers silently ignored; no provider configured → 503 (fail closed).
 */
class OtpService
{
    public function __construct(
        private readonly SmsGateway $sms,
        private readonly AccountService $accounts,
        private readonly TokenService $tokens,
    ) {}

    /** @return array{challenge_id:string, expires_in:int, resend_after_seconds:int} */
    public function request(string $rawPhone, string $locale, ?string $ip): array
    {
        $cfg = config('ironworks.otp');
        $e164 = PhoneNumber::normalize($rawPhone);
        $phoneHash = PhoneHasher::hash($e164);
        // Mock mode exists only on a developer laptop and in automated tests (owner rule, 2026-12-06).
        // Staging and production follow the real rules and need a real, approved SMS provider.
        $mock = app()->environment(['local', 'testing']);
        $production = ! $mock;
        $reserved = TestNumbers::isReserved($e164);

        // In mock mode only the reserved synthetic numbers work, so a real person can never
        // receive a code from a test system. (Openly refused: enumeration is not a concern there.)
        if ($mock && ! $reserved) {
            throw new DomainException('otp.test_numbers_only', 422);
        }
        // Outside mock mode, reserved numbers are silently ignored: same response, unusable challenge.
        $silent = $production && $reserved;

        $this->throttleByIp($ip, (int) $cfg['per_ip_per_hour']);
        $this->throttleByPhone($phoneHash, (int) $cfg['resend_cooldown_seconds'], (int) $cfg['per_phone_per_hour']);

        $testCode = is_string($cfg['test_code']) && preg_match('/^\d{6}$/', $cfg['test_code']) === 1 ? $cfg['test_code'] : null;
        $code = (! $production && $testCode !== null) ? $testCode : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        // SMS goes only to real numbers in production. Reserved numbers never receive SMS anywhere.
        $sendSms = $production && ! $reserved;

        if ($sendSms && $this->sentToday() >= (int) $cfg['daily_sms_cap']) {
            throw new DomainException('otp.unavailable', 503);
        }

        $id = (string) Str::uuid7();
        $challenge = OtpChallenge::create([
            'id' => $id,
            'phone_hash' => $phoneHash,
            'phone_e164' => $e164,
            'purpose' => 'login',
            'code_hash' => $silent ? Secrets::keyedHash('otp-void', Str::random(40)) : Secrets::keyedHash('otp', $id.':'.$code),
            'ip_hash' => $ip !== null ? Secrets::keyedHash('ip', $ip) : null,
            'locale' => in_array($locale, config('ironworks.locales'), true) ? $locale : 'en',
            'sms_sent' => false,
            'expires_at' => now()->addSeconds((int) $cfg['ttl_seconds']),
        ]);

        if ($sendSms) {
            try {
                $this->sms->send($e164, __('sms.otp', ['code' => $code, 'minutes' => intdiv((int) $cfg['ttl_seconds'], 60)], $challenge->locale));
                $challenge->update(['sms_sent' => true]);
            } catch (SmsUnavailable) {
                $challenge->update(['consumed_at' => now()]); // unusable
                throw new DomainException('otp.unavailable', 503);
            }
        }

        return [
            'challenge_id' => $id,
            'expires_in' => (int) $cfg['ttl_seconds'],
            'resend_after_seconds' => (int) $cfg['resend_cooldown_seconds'],
        ];
    }

    /**
     * @param  array{platform:string, app_version:string, locale?:string, push_token?:string}  $device
     * @return array<string, mixed> token pair + is_new_user
     */
    public function verify(string $challengeId, string $code, array $device, ?string $ip): array
    {
        [$user, $isNew] = $this->verifiedUser($challengeId, $code, $device['locale'] ?? null);
        $deviceModel = $this->registerDevice($user, $device);

        return $this->tokens->startSession($user, $deviceModel, $ip) + ['is_new_user' => $isNew];
    }

    /**
     * Website sign-in (IW-050): same code check and limits as the app, but the browser gets a server-side session
     * (cookie) instead of tokens. The session is an ordinary auth session, so it shows in /me/sessions and can be
     * signed out from the app.
     *
     * @return array{user: User, session: AuthSession, is_new_user: bool}
     */
    public function verifyForWeb(string $challengeId, string $code, ?string $locale, ?string $ip): array
    {
        [$user, $isNew] = $this->verifiedUser($challengeId, $code, $locale);
        $device = $this->registerDevice($user, ['platform' => 'web', 'app_version' => 'web', 'locale' => $locale]);

        return ['user' => $user, 'session' => $this->tokens->startWebSession($user, $device, $ip), 'is_new_user' => $isNew];
    }

    /** @return array{0: User, 1: bool} */
    private function verifiedUser(string $challengeId, string $code, ?string $locale): array
    {
        $maxAttempts = (int) config('ironworks.otp.max_attempts');

        $phone = DB::transaction(function () use ($challengeId, $code, $maxAttempts) {
            $challenge = Str::isUuid($challengeId) ? OtpChallenge::whereKey($challengeId)->lockForUpdate()->first() : null;
            if ($challenge === null || $challenge->consumed_at !== null || $challenge->expires_at->isPast() || $challenge->attempts >= $maxAttempts) {
                return null;
            }

            $ok = hash_equals($challenge->code_hash, Secrets::keyedHash('otp', $challenge->id.':'.$code));
            if (! $ok) {
                $challenge->increment('attempts');

                return null;
            }
            $challenge->update(['consumed_at' => now()]);

            return [$challenge->phone_e164, $challenge->locale];
        });

        if ($phone === null) {
            throw new DomainException('auth.otp_invalid', 401);
        }
        [$e164, $challengeLocale] = $phone;

        $isNew = ! User::where('phone_hash', PhoneHasher::hash($e164))->exists();
        $user = $this->accounts->findOrCreateByPhone($e164, $locale ?? $challengeLocale);
        if (! $this->tokens->userMaySignIn($user)) {
            throw new DomainException('account.closed', 403);
        }

        return [$user, $isNew];
    }

    private function registerDevice(User $user, array $device): Device
    {
        $pushToken = $device['push_token'] ?? null;
        $attrs = [
            'user_id' => $user->id,
            'platform' => $device['platform'],
            'app_version' => $device['app_version'] ?? null,
            'locale' => in_array($device['locale'] ?? '', config('ironworks.locales'), true) ? $device['locale'] : $user->preferred_locale,
            'last_seen_at' => now(),
        ];

        if ($pushToken !== null && $pushToken !== '') {
            // A push token belongs to one phone install; move it to whoever signed in on it now.
            $hash = Secrets::keyedHash('push', $pushToken);

            return Device::updateOrCreate(['push_token_hash' => $hash], $attrs + ['push_token' => $pushToken]);
        }

        return Device::create($attrs);
    }

    private function throttleByIp(?string $ip, int $perHour): void
    {
        if ($ip === null) {
            return;
        }
        $key = 'otp-ip:'.Secrets::keyedHash('ip', $ip);
        if (RateLimiter::tooManyAttempts($key, $perHour)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 3600);
    }

    private function throttleByPhone(string $phoneHash, int $cooldown, int $perHour): void
    {
        $recent = OtpChallenge::where('phone_hash', $phoneHash)->where('created_at', '>', now()->subHour())->orderByDesc('created_at')->get(['created_at']);

        $last = $recent->first();
        if ($last !== null && $last->created_at->gt(now()->subSeconds($cooldown))) {
            $wait = max(1, $cooldown - (int) $last->created_at->diffInSeconds(now()));
            throw new ThrottleRequestsException(headers: ['Retry-After' => $wait]);
        }
        if ($recent->count() >= $perHour) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => 3600]);
        }
    }

    private function sentToday(): int
    {
        return OtpChallenge::where('sms_sent', true)->where('created_at', '>=', now()->startOfDay())->count();
    }
}
