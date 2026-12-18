<?php

use App\Services\UnpaidLeaveHours as Hours;

require_once __DIR__.'/../app/Services/UnpaidLeaveHours.php';

$policy = ['fixed_monthly_hours' => 160, 'daily_regular_hours' => 8];
$paid = [
    '2026-12-01' => ['leave_type' => 'annual'],
    '2026-12-02' => ['leave_type' => 'family'],
    '2026-12-03' => ['leave_type' => 'study'],
    '2026-12-23' => ['leave_type' => 'sick', 'is_pending_proof' => true],
];
$unpaid = ['2026-12-28' => ['leave_type' => 'unpaid']];
$converted = ['2026-12-23' => ['leave_type' => 'unpaid', 'is_unpaid_conversion' => true]];
$cases = [
    'paid and pending leave preserve target' => [Hours::target($policy, Hours::days($paid)), 160.0],
    'only unpaid reduces target' => [Hours::target($policy, Hours::days($paid + $unpaid)), 152.0],
    'converted once despite both markers' => [Hours::days($converted + $paid + $unpaid), 2.0],
    'conversion flag on original sick type' => [Hours::days([['leave_type' => 'sick', 'is_unpaid_conversion' => true]]), 1.0],
    'actual hours already reduced' => [Hours::payable(152, $policy, 1), 152.0],
    'do not inflate short attendance' => [Hours::payable(24, $policy, 1), 24.0],
    'paid credits cannot mask unpaid leave' => [Hours::payable(176, $policy, 1), 152.0],
    'general contractor has no target' => [Hours::target($policy + ['arrangement' => 'general_contractor'], 1), null],
    'fractional leave' => [Hours::days([['leave_type' => 'unpaid', 'is_half_day' => true]]), 0.5],
    'configured day' => [Hours::hours(['daily_regular_hours' => 7.5], 2), 15.0],
    'floor at zero' => [Hours::target($policy, 25), 0.0],
];
foreach ($cases as $name => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException("Failed $name: ".var_export($actual, true));
    }
    echo "PASS $name\n";
}
