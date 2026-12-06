<?php

namespace App\Support\Security;

use RuntimeException;

/**
 * Keyed hashing for values we must look up but never store in plain text:
 * phone numbers, one-time codes, tokens, network addresses (PRIV-02, SEC-01, SEC-07).
 *
 * Key: IRONWORKS_LOOKUP_KEY (separate from APP_KEY so APP_KEY rotation never breaks sign-in).
 * Only in local/testing environments is a key derived from APP_KEY used for convenience;
 * staging and production refuse to run without the dedicated key (fail closed).
 */
final class Secrets
{
    public static function keyedHash(string $context, string $value): string
    {
        return hash_hmac('sha256', $context.':'.$value, self::lookupKey());
    }

    /** Random URL-safe token with a recognizable prefix (helps secret scanners). */
    public static function randomToken(string $prefix, int $bytes = 32): string
    {
        return $prefix.rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    private static function lookupKey(): string
    {
        $key = (string) config('ironworks.security.lookup_key');
        if ($key !== '') {
            return $key;
        }
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('IRONWORKS_LOOKUP_KEY must be set outside local and testing environments.');
        }

        return hash_hkdf('sha256', (string) config('app.key'), 32, 'ironworks-lookup');
    }
}
