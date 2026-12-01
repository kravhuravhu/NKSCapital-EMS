<?php

namespace Tests\Unit;

use App\Services\WorkingDayService;
use PHPUnit\Framework\TestCase;

class StatutoryHolidaysTest extends TestCase
{
    public function test_easter_sunday(): void
    {
        $this->assertSame('2026-04-05', WorkingDayService::easterSunday(2026)->format('Y-m-d'));
        $this->assertSame('2027-03-28', WorkingDayService::easterSunday(2027)->format('Y-m-d'));
        $this->assertSame('2022-04-17', WorkingDayService::easterSunday(2022)->format('Y-m-d'));
    }

    public function test_2026_calendar(): void
    {
        $holidays = WorkingDayService::statutoryForYear(2026);

        $this->assertSame([
            '2026-01-01', '2026-03-21', '2026-04-03', '2026-04-06', '2026-04-27', '2026-05-01', '2026-06-16',
            '2026-08-09', '2026-08-10', '2026-09-24', '2026-12-16', '2026-12-25', '2026-12-26',
        ], array_keys($holidays));

        $this->assertSame('Good Friday', $holidays['2026-04-03']);
        $this->assertSame('Family Day', $holidays['2026-04-06']);
    }

    public function test_sunday_holiday_moves_to_monday_but_saturday_does_not(): void
    {
        $holidays = WorkingDayService::statutoryForYear(2026);

        $this->assertArrayHasKey('2026-08-10', $holidays);      // 9 Aug is a Sunday
        $this->assertStringContainsString('observed', $holidays['2026-08-10']);
        $this->assertArrayNotHasKey('2026-03-23', $holidays);   // 21 Mar is a Saturday
    }

    public function test_observed_day_skips_a_holiday_that_already_sits_on_the_monday(): void
    {
        // 25 Dec 2022 was a Sunday and 26 Dec is Day of Goodwill, so the observed day is the 27th
        $holidays = WorkingDayService::statutoryForYear(2022);

        $this->assertSame('Day of Goodwill', $holidays['2022-12-26']);
        $this->assertSame('Christmas Day (observed)', $holidays['2022-12-27']);
        $this->assertSame("New Year's Day (observed)", WorkingDayService::statutoryForYear(2023)['2023-01-02']);
    }
}