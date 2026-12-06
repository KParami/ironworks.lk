<?php

namespace Tests\Unit;

use App\Domain\Staff\Support\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RFC 6238 Appendix B test vectors (SHA-1, 8 digits) + 6-digit use and edge cases. */
class TotpTest extends TestCase
{
    /** The RFC's published test key "12345678901234567890" (ASCII), as Base32. Public test data. */
    private static function rfcSecret(): string
    {
        return Totp::base32Encode('12345678901234567890');
    }

    /** @return array<string, array{int, string}> */
    public static function rfcVectors(): array
    {
        return [
            't=59' => [59, '94287082'],
            't=1111111109' => [1111111109, '07081804'],
            't=1111111111' => [1111111111, '14050471'],
            't=1234567890' => [1234567890, '89005924'],
            't=2000000000' => [2000000000, '69279037'],
            't=20000000000' => [20000000000, '65353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_rfc6238_vectors(int $time, string $expected): void
    {
        $this->assertSame($expected, Totp::codeAt(self::rfcSecret(), Totp::stepAt($time), 8));
    }

    public function test_base32_round_trip_and_secret_size(): void
    {
        $this->assertSame('GEZDGNBVGY3T'.'QOJQGEZDGNBV'.'GY3TQOJQ', self::rfcSecret()); // RFC 4648 encoding
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::rfcSecret()));
        $secret = Totp::newSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertSame(20, strlen(Totp::base32Decode($secret)));
    }

    public function test_match_accepts_window_and_rejects_others(): void
    {
        $now = 1_800_000_000;
        $step = Totp::stepAt($now);
        $this->assertSame($step, Totp::match(self::rfcSecret(), Totp::codeAt(self::rfcSecret(), $step), $now, 1));
        $this->assertSame($step - 1, Totp::match(self::rfcSecret(), Totp::codeAt(self::rfcSecret(), $step - 1), $now, 1));
        $this->assertNull(Totp::match(self::rfcSecret(), Totp::codeAt(self::rfcSecret(), $step - 3), $now, 1));
        $this->assertNull(Totp::match(self::rfcSecret(), 'abcdef', $now, 1));
        $this->assertNull(Totp::match(self::rfcSecret(), '12345', $now, 1));
    }

    public function test_provisioning_uri_has_no_extra_parameters(): void
    {
        $uri = Totp::provisioningUri('IRONWORKS.LK', 'staff@example.test', self::rfcSecret());
        $this->assertStringStartsWith('otpauth://totp/IRONWORKS.LK:staff%40example.test?secret='.self::rfcSecret(), $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
