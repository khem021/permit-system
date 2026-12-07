<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Working-day arithmetic for charter compliance. Fixed-date regular holidays
 * (RA 9492 as amended) only; movable religious holidays are not modelled, the
 * same simplification the dataset generator makes.
 */
final class Calendar
{
    private const FIXED_HOLIDAYS = [
        '01-01', '04-09', '05-01', '06-12', '08-21',
        '11-01', '11-30', '12-08', '12-25', '12-30', '12-31',
    ];

    public static function isWorkday(\DateTimeImmutable $d): bool
    {
        if ((int) $d->format('N') >= 6) {
            return false;
        }
        return !in_array($d->format('m-d'), self::FIXED_HOLIDAYS, true);
    }

    public static function addWorkdays(\DateTimeImmutable $d, int $days): \DateTimeImmutable
    {
        while ($days > 0) {
            $d = $d->modify('+1 day');
            if (self::isWorkday($d)) {
                $days--;
            }
        }
        return $d;
    }

    public static function workdaysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        $n = 0;
        $d = $from->setTime(0, 0);
        $end = $to->setTime(0, 0);
        while ($d < $end) {
            $d = $d->modify('+1 day');
            if (self::isWorkday($d)) {
                $n++;
            }
        }
        return $n;
    }
}
