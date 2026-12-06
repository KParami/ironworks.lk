<?php

namespace App\Domain\Staff\Support;

use InvalidArgumentException;

/**
 * Time-based one-time passwords, RFC 6238 (HMAC-SHA1, 30-second steps, 6 digits) — the
 * format Google Authenticator, Microsoft Authenticator and Authy all accept (ADR-015).
 * Verified against the RFC 6238 Appendix B test vectors in tests/Unit/TotpTest.php.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** New random secret: 20 bytes (160 bits, RFC 4226 recommendation) as Base32. */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function stepAt(int $unixTime): int
    {
        return intdiv($unixTime, self::PERIOD);
    }

    public static function codeAt(string $base32Secret, int $step, int $digits = self::DIGITS): string
    {
        $key = self::base32Decode($base32Secret);
        $counter = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Returns the matching step within ±$window of $now, or null. Constant-time compare.
     * The caller must reject steps <= the last accepted step (replay protection).
     */
    public static function match(string $base32Secret, string $code, int $now, int $window): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }
        $current = self::stepAt($now);
        $found = null;
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::codeAt($base32Secret, $current + $i), $code)) {
                $found ??= $current + $i;
            }
        }

        return $found;
    }

    /** otpauth:// link for authenticator apps (manual key entry also works). */
    public static function provisioningUri(string $issuer, string $account, string $base32Secret): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($account);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $base32Secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(str_replace([' ', '='], '', $text));
        if ($text === '' || strspn($text, self::ALPHABET) !== strlen($text)) {
            throw new InvalidArgumentException('Invalid Base32 secret.');
        }
        $bits = '';
        foreach (str_split($text) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
