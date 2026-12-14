<?php

use App\Services\TimesheetPresentation as Report;

require_once __DIR__.'/../app/Services/TimesheetPresentation.php';

$check = static function (bool $ok, string $label): void {
    if (! $ok) {
        throw new RuntimeException("FAIL $label");
    }
    echo "PASS $label\n";
};

$friday = ['work_date' => '2026-12-11', 'entry_type' => 'work', 'task_description' => 'Other — QA- Training | Documentation'];
$rows = [
    $friday + ['hours_worked' => 8, 'hour_category' => 'standard'],
    $friday + ['hours_worked' => 2, 'hour_category' => 'overtime'],
    ['work_date' => '2026-12-13', 'entry_type' => 'work', 'project_id' => 7, 'project' => ['project_code' => 'QA-PROJ-001'],
        'hours_worked' => 3, 'hour_category' => 'weekend_holiday', 'is_wfh' => true],
    ['work_date' => '2026-12-14', 'entry_type' => 'leave', 'task_description' => 'Annual leave', 'hours_worked' => 8],
    ['work_date' => '2026-12-16', 'entry_type' => 'holiday', 'hours_worked' => 0],
    ['work_date' => '2026-12-25', 'entry_type' => 'holiday', 'hours_worked' => 0],
];
$report = Report::table(array_reverse($rows));
$days = $report['groups'];
$first = array_values($days['2026-12-11'])[0];
$check(count($days) === 5 && count(reset($days)) === 1 && $first['total'] == 10, 'One Friday with standard and overtime');
$check($first['project'] === 'Other — QA- Training' && $first['description'] === 'Documentation', 'Manual task and description');
$check(array_values($days['2026-12-13'])[0]['wfh'] === 'Yes', 'Weekend WFH');
$check(isset($days['2026-12-16'], $days['2026-12-25']), 'Zero-hour holidays retained');
$expected = ['regular' => 16, 'overtime' => 2, 'weekend' => 3, 'total' => 21];
$check($report['totals'] == $expected, 'Paid leave and extras counted once');
$sheet = ['total_overtime_hours' => 2, 'total_weekend_holiday_hours' => 3];
$check(Report::summary($sheet + ['total_regular_hours' => 16]) == $expected, 'PR component sum');
$check(Report::summary($sheet + ['total_hours' => 21]) == $expected, 'PS inclusive total');
$extra = [ ['is_wfh' => true], ['project_id' => 1], ['project_id' => 2], ['task_description' => 'QA- Review'] ];
$mixed = Report::table(array_merge($rows, array_map(fn ($a) => $a + $rows[0], $extra)));
$check(count($mixed['groups']['2026-12-11']) === 5, 'Distinct tasks, projects and WFH retained');
$check(Report::table([$friday + ['is_overtime' => true, 'hours_worked' => 1.25]])['totals']['overtime'] === 1.25, 'Legacy overtime');
$check(Report::table([])['totals']['total'] == 0, 'Empty sheet');
$check(Report::finalizedAtL1(['status' => 'approved', 'final_approval_level' => 'l1']), 'L1 direct finalization');
$check(! Report::finalizedAtL1(['status' => 'approved', 'final_approval_level' => 'l2']), 'L2 approval retained');
$check(! Report::finalizedAtL1(['status' => 'pending_l2', 'final_approval_level' => 'l1']), 'Pending L2 retained');

$holidayWork = ['work_date' => '2026-12-16', 'hour_category' => 'weekend_holiday', 'hours_worked' => 1.5];
$holiday = Report::table([$rows[4], $holidayWork]);
$check(count($holiday['groups']) === 1 && $holiday['totals']['weekend'] === 1.5, 'Holiday marker and holiday work share a date');
$check(! Report::finalizedAtL1(['status' => 'approved']), 'Missing approval level is not inferred');
