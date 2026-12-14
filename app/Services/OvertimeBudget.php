<?php

namespace App\Services;

final class OvertimeBudget
{
    // Zero represents a project-neutral allowance, including manual tasks.
    public static function byDate(iterable $approvals): array
    {
        $budget = [];
        foreach ($approvals as $approval) {
            $project = (int) $approval->project_id;
            foreach ($approval->approved_dates ?? [] as $date => $hours) {
                $budget[$date][$project] = round(($budget[$date][$project] ?? 0) + $hours, 2);
            }
        }
        ksort($budget);

        return $budget;
    }

    public static function problems(array $budget, array $usage): array
    {
        $errors = [];
        foreach ($usage as $date => $projects) {
            $available = $budget[$date] ?? [];
            // Use dedicated hours first. Share the unrestricted remainder only once.
            $shared = $available[0] ?? 0;
            foreach ($projects as $project => $hours) {
                $dedicated = $project ? ($available[$project] ?? 0) : 0;
                $shared -= max(0, $hours - $dedicated);
            }
            if (round($shared, 2) < 0) {
                $errors[] = "Extra hours on {$date} exceed the approval for the selected projects or manual tasks.";
            }
        }

        return $errors;
    }
}
