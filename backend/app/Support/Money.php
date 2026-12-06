<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * LKR amounts as exact integer cents (CLAUDE.md §5: never floats). Input and output are decimal strings "1234.50".
 */
final class Money
{
    public const PATTERN = '/^-?\d{1,12}(\.\d{1,2})?$/';

    public static function toCents(string $amount): int
    {
        $amount = trim($amount);
        if (preg_match(self::PATTERN, $amount) !== 1) {
            throw new InvalidArgumentException('Not a money amount');
        }
        $negative = str_starts_with($amount, '-');
        [$whole, $frac] = array_pad(explode('.', ltrim($amount, '-'), 2), 2, '');
        $cents = ((int) $whole) * 100 + (int) str_pad($frac, 2, '0');

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "1234567.5" → "1,234,567.50" for display. */
    public static function format(string|int $amount): string
    {
        $cents = is_int($amount) ? $amount : self::toCents($amount);
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign.number_format(intdiv($abs, 100)).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
