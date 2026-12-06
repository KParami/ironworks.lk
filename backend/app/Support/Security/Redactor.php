<?php

namespace App\Support\Security;

/**
 * Removes secrets and personal identifiers before anything is written to logs or audit
 * metadata (SEC-07, PRIV-02): passwords, codes, tokens, NIC numbers, phone numbers.
 * Deliberately over-redacts: a lost detail in a log is cheap, a leaked NIC is not.
 */
final class Redactor
{
    public const MASK = '[redacted]';

    /** Keys whose values are always removed (compared lower-case). */
    private const KEYS = [
        'password', 'password_confirmation', 'passwd', 'secret', 'token', 'access_token', 'refresh_token',
        'otp', 'code', 'test_code', 'nic', 'nic_number', 'phone', 'phone_e164', 'mobile', 'msisdn',
        'authorization', 'cookie', 'set-cookie', 'recovery_code', 'mfa_secret', 'api_key', 'key', 'ip', 'email_body',
    ];

    private const KEY_SUFFIXES = ['_token', '_secret', '_password', '_phone', '_nic', '_otp', '_key'];

    /** Value patterns removed wherever they appear in text. */
    private const PATTERNS = [
        '/\b(?:iwa|iwr)_[A-Za-z0-9_\-]{10,}/',                     // our access/refresh tokens
        '/\bBearer\s+[A-Za-z0-9._\-~+\/]+=*/i',                     // any bearer token
        '/\b[0-9]{9}[VvXx]\b/',                                     // old NIC
        '/\b(?:19|20)[0-9]{10}\b/',                                 // new NIC (12 digits)
        '/(?<![\w+])\+?94\s?7[0-9](?:[\s-]?[0-9]){7}\b/',           // Sri Lankan mobile, +94 form
        '/(?<![\w+])07[0-9](?:[\s-]?[0-9]){7}\b/',                  // Sri Lankan mobile, 07x form
        '/(?<![\w])\+[1-9][0-9]{8,14}\b/',                          // any E.164 number
    ];

    public static function text(string $value): string
    {
        return (string) preg_replace(self::PATTERNS, self::MASK, $value);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function array(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::sensitiveKey($key)) {
                $out[$key] = self::MASK;

                continue;
            }
            $out[$key] = self::value($value, $depth);
        }

        return $out;
    }

    public static function value(mixed $value, int $depth = 0): mixed
    {
        return match (true) {
            is_string($value) => self::text($value),
            is_array($value) => $depth > 5 ? self::MASK : self::array($value, $depth + 1),
            is_int($value), is_bool($value), $value === null => $value,
            is_float($value) => (string) $value,
            $value instanceof \Stringable => self::text((string) $value),
            $value instanceof \Throwable => get_class($value).': '.self::text($value->getMessage()),
            default => get_debug_type($value),
        };
    }

    public static function sensitiveKey(string $key): bool
    {
        $k = strtolower($key);
        if (in_array($k, self::KEYS, true)) {
            return true;
        }
        foreach (self::KEY_SUFFIXES as $suffix) {
            if (str_ends_with($k, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
