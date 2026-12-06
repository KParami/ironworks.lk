<?php

namespace App\Domain\Identity\Support;

use RuntimeException;

/**
 * Keyed hash used to find a user by phone without storing the number in plain text (PRIV-02).
 *
 * Uses IRONWORKS_LOOKUP_KEY (separate from APP_KEY so rotating APP_KEY never breaks logins).
 * Outside production, falls back to a key derived from APP_KEY for convenience.
 */
final class PhoneHasher
{
    public static function hash(string $e164): string
    {
        return hash_hmac('sha256', 'phone:'.$e164, self::key());
    }

    private static function key(): string
    {
        $key = (string) config('ironworks.security.lookup_key');
        if ($key !== '') {
            return $key;
        }
        if (app()->environment('production')) {
            throw new RuntimeException('IRONWORKS_LOOKUP_KEY must be set in production.');
        }

        return hash_hkdf('sha256', (string) config('app.key'), 32, 'ironworks-phone-lookup');
    }
}
