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
}
