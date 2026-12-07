<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Quantities (kg, m, bags…) as exact integer thousandths — numeric(14,3) in the database, never floats.
 * Input and output are decimal strings "12.5".
 */
final class Quantity
{
    public const PATTERN = '/^-?\d{1,11}(\.\d{1,3})?$/';

    public static function toMilli(string $qty): int
    {
        $qty = trim($qty);
        if (preg_match(self::PATTERN, $qty) !== 1) {
            throw new InvalidArgumentException('Not a quantity');
        }
        $negative = str_starts_with($qty, '-');
        [$whole, $frac] = array_pad(explode('.', ltrim($qty, '-'), 2), 2, '');
        $m = ((int) $whole) * 1000 + (int) str_pad($frac, 3, '0');

        return $negative ? -$m : $m;
    }

    /** 12500 → "12.5", 3000 → "3" (no trailing zeros). */
    public static function fromMilli(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);
        $frac = rtrim(str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT), '0');

        return $sign.intdiv($abs, 1000).($frac === '' ? '' : '.'.$frac);
    }

    public static function normal(string $qty): string
    {
        return self::fromMilli(self::toMilli($qty));
    }

    /** Price × quantity in whole cents, rounded half up to the cent. */
    public static function times(string $price, string $qty): int
    {
        $p = Money::toCents($price) * self::toMilli($qty);

        return intdiv($p + 500, 1000);
    }
}
