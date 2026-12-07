<?php

namespace App\Domain\Rentals\Support;

/**
 * Price of renting one unit for N days (FR-REN-02), in whole cents: the cheapest mix of month (30 days), week (7 days)
 * and day rates that covers exactly N days. Shown to the customer before they send the request and saved on the booking.
 */
final class RentalPricing
{
    public static function unitCents(int $days, int $dayCents, ?int $weekCents, ?int $monthCents): int
    {
        $best = [0];
        for ($n = 1; $n <= $days; $n++) {
            $c = $best[$n - 1] + $dayCents;
            if ($weekCents !== null && $n >= 7) {
                $c = min($c, $best[$n - 7] + $weekCents);
            }
            if ($monthCents !== null && $n >= 30) {
                $c = min($c, $best[$n - 30] + $monthCents);
            }
            $best[$n] = $c;
        }

        return $best[$days];
    }

    /** Days counted inclusively: 1 to 3 March = 3 days. */
    public static function days(\DateTimeInterface $start, \DateTimeInterface $end): int
    {
        return (int) $start->diff($end)->days + 1;
    }
}
