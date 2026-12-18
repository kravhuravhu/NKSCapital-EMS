<?php

namespace Tests\Feature\Payroll;

use App\Services\PayrollExportService;
use App\Services\TimesheetLeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class PayrollHoursTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_payroll_hours_come_from_the_rows_and_leave_days_are_listed(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-12', 'annual');
        $this->makeLeaveDay($user, '2026-11-13', 'unpaid');

        $sheet = $this->makeTimesheet($user, '2026-11-01', 'approved');
        $this->addWorkRow($sheet, '2026-11-10', 8);
        $this->addWorkRow($sheet, '2026-11-11', 8);
        $this->addWorkRow($sheet, '2026-11-11', 2, true);
        app(TimesheetLeaveService::class)->syncLeaveRows($sheet, $user);

        // A stale stored total must not leak into payroll
        $sheet->update(['total_regular_hours' => 999, 'total_overtime_hours' => 999]);

        $data = app(PayrollExportService::class)->generatePayrollData('2026-11');
        $row = $data['timesheets'][0];

        $this->assertEquals(16, $row['regular_hours']);
        $this->assertEquals(2, $row['overtime_hours']);
        $this->assertSame(2, $row['leave_days']);
        $this->assertSame(1, $row['unpaid_leave_days']);
        $this->assertSame([$sheet->id], $data['summary']['timesheet_ids']);
    }

    public function test_payroll_preserves_fractional_leave_counts(): void
    {
        $user = $this->makeUser();
        $this->makeLeaveDay($user, '2026-11-12', 'annual');
        $this->makeLeaveDay($user, '2026-11-13', 'unpaid', ['is_half_day' => true]);
        $sheet = $this->makeTimesheet($user, '2026-11-01', 'approved');
        $this->addWorkRow($sheet, '2026-11-10', 8);

        $data = app(PayrollExportService::class)->generatePayrollData('2026-11');
        $row = $data['timesheets'][0];
        $this->assertSame(1.5, $row['leave_days']);
        $this->assertSame(1, $row['paid_leave_days']);
        $this->assertSame(0.5, $row['unpaid_leave_days']);
        $this->assertSame(1.5, $data['summary']['total_leave_days']);
        $this->assertSame(0.5, $data['summary']['total_unpaid_leave_days']);
    }

    public function test_exported_timesheets_are_left_out_unless_asked_for(): void
    {
        $user = $this->makeUser();
        $sheet = $this->makeTimesheet($user, '2026-11-01', 'approved');
        $this->addWorkRow($sheet, '2026-11-10', 8);
        $sheet->forceFill(['exported_to_payroll' => true])->save();

        $service = app(PayrollExportService::class);

        $this->assertEmpty($service->generatePayrollData('2026-11')['timesheets']);
        $this->assertCount(1, $service->generatePayrollData('2026-11', null, true)['timesheets']);
    }
}