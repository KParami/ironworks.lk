<?php

namespace App\Domain\Support\Support;

use Illuminate\Support\Carbon;

/**
 * Adds working hours to a moment, counting only the support team's business hours in Sri Lanka time
 * (BOP-03 SLA). Public holidays are not known yet (they need a calendar setting; see doc 14).
 */
final class BusinessHours
{
    /** @param list<int> $days ISO weekdays 1 = Monday … 7 = Sunday */
    public function __construct(private readonly int $startHour, private readonly int $endHour, private readonly array $days, private readonly string $tz = 'Asia/Colombo') {}

    public static function fromSettings(array $v): self
    {
        $days = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $v['support.business_days']), 'is_numeric'))));
        $start = (int) $v['support.business_start_hour'];
        $end = (int) $v['support.business_end_hour'];
        if ($days === [] || $end <= $start) {
            return new self(9, 17, [1, 2, 3, 4, 5]); // safe default if settings are inconsistent
        }

        return new self($start, $end, $days);
    }

    /** Returns a UTC moment `$hours` working hours after `$from`. */
    public function add(Carbon $from, int $hours): Carbon
    {
        $remaining = $hours * 60;
        $t = $from->copy()->setTimezone($this->tz)->second(0);
        for ($guard = 0; $guard < 400 && $remaining > 0; $guard++) {
            $dayStart = $t->copy()->setTime($this->startHour, 0);
            $dayEnd = $this->endHour === 24 ? $t->copy()->addDay()->startOfDay() : $t->copy()->setTime($this->endHour, 0);
            if (! in_array($t->dayOfWeekIso, $this->days, true) || $t->gte($dayEnd)) {
                $t = $t->copy()->addDay()->setTime($this->startHour, 0);

                continue;
            }
            if ($t->lt($dayStart)) {
                $t = $dayStart;
            }
            $available = (int) $t->diffInMinutes($dayEnd);
            if ($remaining <= $available) {
                return $t->copy()->addMinutes($remaining)->utc();
            }
            $remaining -= $available;
            $t = $t->copy()->addDay()->setTime($this->startHour, 0);
        }

        return $t->utc();
    }
}
