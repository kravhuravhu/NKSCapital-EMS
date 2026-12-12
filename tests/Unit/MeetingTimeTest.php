<?php

namespace Tests\Unit;

use App\Support\MeetingTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class MeetingTimeTest extends TestCase
{
    private const TIMEZONE = 'Africa/Johannesburg';

    public function test_local_form_time_survives_an_api_round_trip(): void
    {
        $entered = MeetingTime::local('2026-12-17T09:00', self::TIMEZONE);
        $apiValue = $entered->utc()->toIso8601String();

        $this->assertSame('2026-12-17T07:00:00+00:00', $apiValue);
        $this->assertSame('2026-12-17T09:00', MeetingTime::local($apiValue, self::TIMEZONE)->format('Y-m-d\TH:i'));
        $this->assertSame('20261217T070000Z', $entered->utc()->format('Ymd\THis\Z'));
    }

    public function test_local_date_is_correct_when_utc_is_previous_day(): void
    {
        $this->assertSame(
            '2026-12-17 01:00',
            MeetingTime::local('2026-12-16T23:00:00Z', self::TIMEZONE)->format('Y-m-d H:i'),
        );
    }

    public function test_existing_datetime_keeps_its_instant_and_is_not_mutated(): void
    {
        $original = CarbonImmutable::parse('2026-12-17 08:00:00+01:00');
        $local = MeetingTime::local($original, self::TIMEZONE);

        $this->assertSame('09:00 +02:00', $local->format('H:i P'));
        $this->assertSame('08:00 +01:00', $original->format('H:i P'));
    }
}
