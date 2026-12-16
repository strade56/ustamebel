<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Preview formatidagi sanalar: "13-dek", "9-dekabr, 2028", "13-dek, 11:42". */
class Dates
{
    public static function day(?CarbonInterface $d, bool $year = false): string
    {
        if (! $d) {
            return '';
        }

        return $year
            ? __('date.day_month', ['d' => $d->day, 'm' => __('date.month.'.$d->month)]).', '.$d->year
            : __('date.day_month', ['d' => $d->day, 'm' => __('date.month_short.'.$d->month)]);
    }

    public static function moment(CarbonInterface $d): string
    {
        return self::day($d).', '.$d->format('H:i');
    }
}
