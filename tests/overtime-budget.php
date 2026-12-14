<?php

// Standalone regression checks: php tests/overtime-budget.php
require_once __DIR__ . '/../app/Services/OvertimeBudget.php';

use App\Services\OvertimeBudget;

$friday = '2026-12-11';
$sunday = '2026-12-13';
$manual = (object) ['project_id' => null, 'approved_dates' => [$friday => 2]];
$project = (object) ['project_id' => 7, 'approved_dates' => [$sunday => 3]];
$second = (object) ['project_id' => 8, 'approved_dates' => [$sunday => 1]];
$both = [$manual, $project];
$usage = [$friday => [0 => 2], $sunday => [7 => 3]];

$cases = [
    'Friday draft' => [[$manual], [$friday => [0 => 2]], true],
    'Friday after Sunday approval' => [$both, [$friday => [0 => 2]], true],
    'Combined draft' => [$both, $usage, true],
    'Reverse approval order' => [array_reverse($both), $usage, true],
    'Wrong project' => [$both, [$sunday => [8 => 1]], false],
    'Manual against restricted approval' => [$both, [$sunday => [0 => 1]], false],
    'Unapproved date' => [$both, ['2026-12-12' => [7 => 1]], false],
    'Exceeded by 0.01' => [$both, [$sunday => [7 => 3.01]], false],
    'Shared capacity reused across projects' => [$both, [$friday => [0 => 1.5, 7 => 1]], false],
    'Shared capacity split exactly' => [$both, [$friday => [0 => 1.5, 7 => 0.5]], true],
    'Two independent project budgets' => [[$project, $second], [$sunday => [7 => 3, 8 => 1]], true],
    'Unused hours cannot move between projects' => [[$project, $second], [$sunday => [8 => 2]], false],
    'Sunday removed' => [[$manual], $usage, false],
];

foreach ($cases as $name => [$approvals, $entries, $expected]) {
    $budget = OvertimeBudget::byDate($approvals);
    $allowed = OvertimeBudget::problems($budget, $entries) === [];
    if ($allowed !== $expected) {
        throw new RuntimeException($name);
    }
    echo "PASS {$name}\n";
}
