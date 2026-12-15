<?php

namespace App\Support;

use Carbon\CarbonInterface;

class DisplayTime
{
    public static function format(?CarbonInterface $dt, string $format = 'Y-m-d H:i', string $suffix = ' IST'): string
    {
        if (!$dt) {
            return '';
        }

        $tz = (string) config('app.display_timezone', 'Asia/Kolkata');

        return $dt->copy()->setTimezone($tz)->format($format) . $suffix;
    }
}
