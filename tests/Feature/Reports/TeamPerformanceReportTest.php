<?php

namespace Tests\Feature\Reports;

use App\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class TeamPerformanceReportTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_leave_only_period_lists_the_employee_and_excludes_other_teams(): void
    {
        $manager = $this->makeUser('manager');
        $employee = $this->makeUser('employee', ['manager_id' => $manager->id]);
        $this->makeUser('employee', ['manager_id' => $manager->id]);
        $otherManager = $this->makeUser('manager');
        $unrelated = $this->makeUser('employee', ['manager_id' => $otherManager->id]);

        $this->makeLeaveDay($employee, '2026-12-17', 'study');
        $this->makeLeaveDay($employee, '2026-11-30');
        $this->makeLeaveDay($unrelated, '2026-12-17');

        $report = app(ReportingService::class)->teamPerformanceReport(
            $manager, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'),
        );

        $this->assertSame(2, $report['team_size']);
        $this->assertSame(0, $report['summary']['total_timesheets']);
        $this->assertSame(1, $report['summary']['total_leave_requests']);
        $this->assertSame(1.0, $report['summary']['total_leave_days']);
        $this->assertSame(1.0, $report['leave_breakdown']['study']);
        $this->assertCount(1, $report['by_employee']);
        $row = $report['by_employee']->first();
        $this->assertSame($employee->id, $row['employee']['id']);
        $this->assertSame(0, $row['timesheets_submitted']);
        $this->assertSame(1.0, $row['leave_days']);
    }

    public function test_employee_with_timesheet_and_leave_has_one_row(): void
    {
        $manager = $this->makeUser('manager');
        $employee = $this->makeUser('employee', ['manager_id' => $manager->id]);
        $this->makeTimesheet($employee, '2026-12-01', 'approved');
        $this->makeLeaveDay($employee, '2026-12-17');

        $report = app(ReportingService::class)->teamPerformanceReport(
            $manager, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'),
        );

        $this->assertCount(1, $report['by_employee']);
        $row = $report['by_employee']->first();
        $this->assertSame(1, $row['timesheets_submitted']);
        $this->assertSame(100.0, $row['approval_rate']);
        $this->assertSame(1, $row['leave_requests']);
        $this->assertSame(1.0, $row['leave_days']);
    }
}
