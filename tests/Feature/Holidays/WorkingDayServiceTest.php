<?php

namespace Tests\Feature\Holidays;

use App\Models\PublicHoliday;
use App\Services\WorkingDayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkingDayServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): WorkingDayService
    {
        WorkingDayService::flush();

        return new WorkingDayService();
    }

    public function test_weekends_and_public_holidays_are_not_working_days(): void
    {
        $s = $this->service();

        $this->assertTrue($s->isWorkingDay('2026-11-12'));   // Thursday
        $this->assertFalse($s->isWorkingDay('2026-11-14'));  // Saturday
        $this->assertFalse($s->isWorkingDay('2026-12-16'));  // Day of Reconciliation, a Wednesday
    }

    public function test_counting_working_days_skips_holidays(): void
    {
        $s = $this->service();

        $this->assertSame(21, $s->workingDaysInMonth(Carbon::parse('2026-11-01')));
        $this->assertSame(21, $s->workingDaysInMonth(Carbon::parse('2026-12-01')));  // 23 weekdays, minus 16 Dec and 25 Dec
        $this->assertSame(4, $s->workingDaysBetween(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-18')));
    }

    public function test_company_holidays_apply_after_a_flush(): void
    {
        $s = $this->service();
        $this->assertTrue($s->isWorkingDay('2026-11-12'));

        PublicHoliday::create(['holiday_date' => '2026-11-12', 'name' => 'Office closed', 'kind' => 'company']);
        WorkingDayService::flush();

        $this->assertFalse($s->isWorkingDay('2026-11-12'));
        $this->assertSame('Office closed', $s->holidayName('2026-11-12'));
        $this->assertSame(20, $s->workingDaysInMonth(Carbon::parse('2026-11-01')));
    }

    public function test_inactive_company_holiday_is_ignored(): void
    {
        PublicHoliday::create(['holiday_date' => '2026-11-12', 'name' => 'Off', 'kind' => 'company', 'is_active' => false]);

        $this->assertTrue($this->service()->isWorkingDay('2026-11-12'));
    }

    public function test_leave_over_a_holiday_does_not_count_it(): void
    {
        // Mon 14 Dec to Fri 18 Dec 2026 has one holiday (Wed 16 Dec): four days of leave
        $this->assertSame(4, $this->service()->workingDaysBetween(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-18')));
    }

    public function test_nth_working_day_and_adding_working_days_skip_holidays(): void
    {
        $s = $this->service();

        // Tue 15 Dec: the 2nd working day is Thu 17 Dec because Wed 16 Dec is a holiday
        $this->assertSame('2026-12-17', $s->nthWorkingDayFrom(Carbon::parse('2026-12-15'), 2)->format('Y-m-d'));
        // 3 working days after Mon 14 Dec: Tue 15, Thu 17, Fri 18
        $this->assertSame('2026-12-18', $s->addWorkingDays(Carbon::parse('2026-12-14'), 3)->format('Y-m-d'));
    }
}