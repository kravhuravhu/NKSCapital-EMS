<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class MeetingTime
{
    /** Local form values use the app timezone. Offset-bearing values keep their instant. */
    public static function local(CarbonInterface|string $value, ?string $timezone = null): CarbonImmutable
    {
        $timezone ??= config('app.timezone');

        return CarbonImmutable::parse($value, $timezone)->setTimezone($timezone);
    }
}
