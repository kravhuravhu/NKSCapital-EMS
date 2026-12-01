<?php

namespace Tests\Feature\Timesheets;

use App\Services\TimesheetLeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class TimesheetHolidayRowsTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_public_holidays_are_written_as_rows_not_skipped(): void
    {
        $user = $this->makeUser();
        $sheet = $this->makeTimesheet($user, '2026-12-01');

        $leaveDays = app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user);

        $this->assertSame(0, $leaveDays);
        $dates = $sheet->details()->where('entry_type', 'holiday')->orderBy('work_date')->get()
            ->map(fn ($d) => $d->work_date->format('Y-m-d'))->all();

        $this->assertSame(['2026-12-16', '2026-12-25'], $dates);   // 26 Dec is a Saturday
        $this->assertEquals(0, $sheet->details()->sum('hours_worked'));
    }

    public function test_resync_does_not_duplicate_holiday_rows(): void
    {
        $user = $this->makeUser();
        $sheet = $this->makeTimesheet($user, '2026-12-01');
        $service = app(TimesheetLeaveService::class);

        $service->syncLeaveRows($sheet, $user);
        $service->syncLeaveRows($sheet, $user);

        $this->assertSame(2, $sheet->details()->where('entry_type', 'holiday')->count());
    }

    public function test_leave_recorded_on_a_holiday_shows_as_the_holiday(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-12-16');   // old calendar row that landed on a holiday
        $sheet = $this->makeTimesheet($user, '2026-12-01');

        $leaveDays = app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user);

        $this->assertSame(0, $leaveDays);
        $this->assertSame(1, $sheet->details()->where('entry_type', 'holiday')->whereDate('work_date', '2026-12-16')->count());
    }

    public function test_hours_may_be_logged_on_a_public_holiday(): void
    {
        $user = $this->makeUser();

        $this->assertSame([], app(TimesheetLeaveService::class)->conflicts($user, [
            ['work_date' => '2026-12-16', 'hours_worked' => 8],
        ]));
    }
}
