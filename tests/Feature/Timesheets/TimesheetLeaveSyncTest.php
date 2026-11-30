<?php

namespace Tests\Feature\Timesheets;

use App\Services\TimesheetLeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class TimesheetLeaveSyncTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_approved_leave_becomes_a_zero_hour_leave_row(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-12', 'annual');
        $sheet = $this->makeTimesheet($user, '2026-11-01');

        $count = app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user);

        $this->assertSame(1, $count);

        $row = $sheet->details()->where('entry_type', 'leave')->first();
        $this->assertSame('2026-11-12', $row->work_date->format('Y-m-d'));
        $this->assertEquals(0, $row->hours_worked);
        $this->assertNull($row->project_id);
        $this->assertStringContainsString('Annual', $row->task_description);
    }

    public function test_weekend_leave_is_not_written(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-14'); // Saturday
        $sheet = $this->makeTimesheet($user, '2026-11-01');

        $this->assertSame(0, app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user));
    }

    public function test_leave_rows_do_not_change_hour_totals(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-12');
        $sheet = $this->makeTimesheet($user, '2026-11-01');
        $this->addWorkRow($sheet, '2026-11-10', 8);

        app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user);

        $this->assertEquals(8, $sheet->details()->sum('hours_worked'));
    }

    public function test_resync_removes_leave_that_was_cancelled(): void
    {
        $user = $this->makeUser();
        $day = $this->makeLeaveDay($user, '2026-11-12');
        $sheet = $this->makeTimesheet($user, '2026-11-01');
        $service = app(TimesheetLeaveService::class);

        $service->syncLeaveRows($sheet, $user);
        $day->delete();
        $this->assertSame(0, $service->syncLeaveRows($sheet, $user));
        $this->assertSame(0, $sheet->details()->where('entry_type', 'leave')->count());
    }

    public function test_hours_on_a_leave_day_are_reported_as_a_conflict(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-12');

        $conflicts = app(TimesheetLeaveService::class)->conflicts($user, [
            ['work_date' => '2026-11-12', 'hours_worked' => 8],
            ['work_date' => '2026-11-13', 'hours_worked' => 8],
            ['work_date' => '2026-11-12', 'hours_worked' => 0],
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame('2026-11-12', $conflicts[0]['date']);
    }

    public function test_leave_change_flags_draft_conflicts_and_stale_submitted_sheets(): void
    {
        $user = $this->makeUser();
        $service = app(TimesheetLeaveService::class);

        $draft = $this->makeTimesheet($user, '2026-11-01', 'draft');
        $this->addWorkRow($draft, '2026-11-12', 8);
        $this->makeLeaveDay($user, '2026-11-12');

        $impact = $service->refreshForLeaveChange($user, \Carbon\Carbon::parse('2026-11-12'), \Carbon\Carbon::parse('2026-11-12'));
        $this->assertContains('12 Nov 2026', $impact['conflicts']);

        $draft->update(['status' => 'pending_l1']);
        $impact = $service->refreshForLeaveChange($user, \Carbon\Carbon::parse('2026-11-12'), \Carbon\Carbon::parse('2026-11-12'));
        $this->assertNotEmpty($impact['stale']);
    }
}