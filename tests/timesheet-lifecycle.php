<?php

// Standalone, no application bootstrap or database.
use App\Services\ClientTimesheetLayout as Layout;
use App\Services\TimesheetPresentation as Report;
use App\Services\TimesheetDocumentLayout as Document;

require_once __DIR__.'/../app/Services/ClientTimesheetLayout.php';
require_once __DIR__.'/../app/Services/TimesheetPresentation.php';
require_once __DIR__.'/../app/Services/TimesheetDocumentLayout.php';

$expect = static function ($actual, $expected, string $case): void {
    if ($actual !== $expected) {
        throw new RuntimeException("FAIL $case: ".var_export($actual, true));
    }
    echo "PASS $case\n";
};
$expect(Layout::title('QA-[[period]] Timesheet', 'November 2026'), 'QA-November 2026 Timesheet', 'Prior month');
$expect(Layout::title('[[year]] / [[month]]', 'January 2027'), '2027 / January', 'Year change');
$expect(Layout::title('Client timesheet', 'January 2027'), 'Client timesheet', 'Literal title preserved');
$expect(Document::defaults()['page_break'], 'auto', 'Automatic pagination by default');
$expect(Document::defaults()['blocks']['l1']['format'], 'd M Y', 'Day-first date style');

$zone = 'Africa/Johannesburg';
$sheet = ['level1_approved_at'=>'2026-12-17T08:19:05Z', 'final_approval_level'=>'l1',
    'final_approved_at'=>'2026-12-17 10:19:05.123456'];
$display = static fn ($row, $level) => Report::approvalTime($row, $level, $zone)?->format('d M Y H:i:s T');
$expect($display($sheet, 'l1'), '17 Dec 2026 12:19:05 SAST', 'Signed UTC snapshot wins over historical L1 drift');
$expect($display($sheet, 'l2'), null, 'No second signature');
$sheet['final_approval_level'] = 'l2';
$sheet['final_approved_at'] = '2026-12-31T23:01:02+00:00';
$expect($display($sheet, 'l2'), '01 Jan 2027 01:01:02 SAST', 'L2 local calendar rollover');
$expect($display($sheet, 'l1'), '17 Dec 2026 10:19:05 SAST', 'Independent L1 time');
$expect($display(['level2_approved_at'=>'2026-11-10 09:15:00'], 'l2'), '10 Nov 2026 09:15:00 SAST', 'Legacy local time');

$projects = [
    ['id'=>1, 'start_date'=>'2026-12-11'],
    ['id'=>2, 'assigned_date'=>'2026-11-01', 'assigned_until'=>'2026-11-30'],
];
$expect(Report::projectForDate($projects, '2026-11-27'), 2, 'November skips December project');
$expect(Report::projectForDate($projects, '2026-11-29', 1), null, 'Restricted approval cannot switch projects');
$expect(Report::projectForDate($projects, '2026-11-30', 2), 2, 'Assignment end inclusive');
$expect(Report::projectForDate($projects, '2026-12-01', 2), null, 'Expired assignment excluded');
$expect(Report::projectForDate($projects, '2026-10-31'), 'other', 'Manual option when none eligible');

$windows = [
    ['id'=>30, 'start_date'=>'2026-11-01', 'end_date'=>'2026-11-30'],
    ['id'=>1, 'start_date'=>'2026-12-11', 'assigned_date'=>'2026-12-13', 'assigned_until'=>'2026-12-20'],
    ['id'=>2, 'assigned_date'=>'2026-12-15', 'end_date'=>'2026-12-31'],
];
$options = static fn ($date) => array_column(Report::projectsForDate($windows, $date), 'id');
$expect($options('2026-10-31'), [], 'October excludes later projects');
$expect($options('2026-11-01'), [30], 'Project start inclusive');
$expect($options('2026-11-30'), [30], 'Project end inclusive');
$expect($options('2026-12-12'), [], 'Project exists but assignment has not begun');
$expect($options('2026-12-13'), [1], 'Assignment start inclusive');
$expect($options('2026-12-20'), [1,2], 'Both projects available through last assigned day');
$expect($options('2026-12-21'), [2], 'Ended assignment hidden');
$expect($options('2027-01-01'), [], 'No expired projects after year end');
$expect(Report::projectsForDate([['id'=>5]], ''), [], 'Empty date has no project choices');
$expect(Report::projectsForDate([['id'=>5]], '2026-12-15'), [['id'=>5]], 'Open dates allowed');
$expect(Report::selectionForDate($windows, '2026-12-16', '2'), '2', 'Keep valid non-default string ID');
$expect(Report::selectionForDate($windows, '2026-12-16', 'other'), 'other', 'Preserve manual tasks');
$expect(Report::selectionForDate($windows, '2026-12-21', 1), '', 'No silent reassignment');
$expect(Report::selectionForDate($windows, '2026-12-12', 1), 'other', 'Require manual task if no match');
$expect(Report::selectionForDate($windows, '2026-12-16', 999), '', 'Unknown project rejected');
$expect(Report::projectForDate($windows, '2026-12-21', 1), null, 'Restricted hours stay with original project');
