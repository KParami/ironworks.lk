<?php

namespace App\Domain\Identity\Support;

/**
 * Reserved synthetic numbers +94700000000 – +94700009999 (CLAUDE.md §5).
 * Non-production: the ONLY numbers that can request codes; no SMS is ever sent to them.
 * Production: refused, so test numbers can never reach a real person.
 */
final class TestNumbers
{
    public static function isReserved(string $e164): bool
    {
        // Pattern lives in config (not env) so automated tests can exercise the "real number" path
        // without ever writing a real person's number into the code base.
        return preg_match((string) config('ironworks.otp.reserved_pattern', '/^\+9470000\d{4}$/'), $e164) === 1;
    }
}
