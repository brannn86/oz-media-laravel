<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Office hours for approval SLAs (SOP Bab 5-2): Monday to Friday, 09:00–17:00 WIB.
 * shortcut: no public holidays, add a holidays list if SLA alerts fire on libur nasional.
 */
final class WorkingHours
{
    public const START = 9;

    public const END = 17;

    public const TIMEZONE = 'Asia/Jakarta';

    /** The moment $minutes of working time have passed since $from. */
    public static function addMinutes(CarbonInterface $from, int $minutes): CarbonImmutable
    {
        $at = CarbonImmutable::instance($from)->setTimezone(self::TIMEZONE);

        while (true) {
            if ($at->isWeekend() || $at->hour >= self::END) {
                $at = $at->addDay()->setTime(self::START, 0);

                continue;
            }

            if ($at->hour < self::START) {
                $at = $at->setTime(self::START, 0);
            }

            $leftToday = (int) $at->diffInMinutes($at->setTime(self::END, 0));

            if ($minutes <= $leftToday) {
                return $at->addMinutes($minutes);
            }

            $minutes -= $leftToday;
            $at = $at->addDay()->setTime(self::START, 0);
        }
    }

    /** The $n-th working day (Mon–Fri) of the month containing $day. */
    public static function nthWorkingDayOfMonth(CarbonInterface $day, int $n): CarbonImmutable
    {
        $at = CarbonImmutable::instance($day)->setTimezone(self::TIMEZONE)->startOfMonth();

        while ($at->isWeekend() || --$n > 0) {
            $at = $at->addDay();
        }

        return $at;
    }

    /** Working days after $from's date, up to and including $to's date (0 when $to isn't later). */
    public static function workingDaysBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $at = CarbonImmutable::instance($from)->setTimezone(self::TIMEZONE)->startOfDay();
        $end = CarbonImmutable::instance($to)->setTimezone(self::TIMEZONE)->startOfDay();
        $days = 0;

        while ($at->lt($end)) {
            $at = $at->addDay();
            $days += $at->isWeekend() ? 0 : 1;
        }

        return $days;
    }
}
