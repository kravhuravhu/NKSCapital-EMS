<?php

namespace App\Services;

final class TimesheetPresentation
{
    public static function finalizedAtL1(array $sheet): bool
    {
        return ($sheet['status'] ?? '') === 'approved'
            && strtolower($sheet['final_approval_level'] ?? '') === 'l1';
    }

    public static function summary(array $sheet): array
    {
        $weekend = (float) ($sheet['total_weekend_holiday_hours'] ?? 0);
        $overtime = (float) ($sheet['total_overtime_hours'] ?? 0);
        // PS reports an inclusive total. PR stores the three components.
        $regular = (float) ($sheet['total_regular_hours'] ?? max(0, ($sheet['total_hours'] ?? 0) - $overtime - $weekend));
        $total = round($regular + $overtime + $weekend, 2);

        return compact('regular', 'overtime', 'weekend', 'total');
    }

    public static function table(iterable $entries): array
    {
        $groups = [];
        $totals = ['regular' => 0, 'overtime' => 0, 'weekend' => 0, 'total' => 0];
        foreach ($entries as $entry) {
            $date = $entry['work_date'];
            $date = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr($date, 0, 10);
            $kind = $entry['entry_type'] ?? 'work';
            $description = trim($entry['task_description'] ?? '');
            $project = $entry['project']['project_code'] ?? $entry['project']['name'] ?? 'Other';
            if ($kind !== 'work') {
                $project = ucfirst($kind);
            } elseif (empty($entry['project_id']) && str_starts_with($description, 'Other — ')) {
                [$project, $description] = array_pad(explode(' | ', $description, 2), 2, '');
            }
            $wfh = $kind === 'work' ? (! empty($entry['is_wfh']) ? 'Yes' : 'No') : '—';
            $key = serialize([$kind, $entry['project_id'] ?? null, $project, $description, $wfh]);
            $groups[$date][$key] ??= compact('date', 'project', 'description', 'wfh') + array_fill_keys(array_keys($totals), 0);
            $category = match ($entry['hour_category'] ?? null) {
                'weekend_holiday' => 'weekend',
                'standard' => 'regular',
                'overtime' => 'overtime',
                default => ! empty($entry['is_overtime']) ? 'overtime' : 'regular',
            };
            $hours = (float) $entry['hours_worked'];
            foreach ([$category, 'total'] as $column) {
                $groups[$date][$key][$column] += $hours;
                $totals[$column] += $hours;
            }
        }
        ksort($groups);

        return compact('groups', 'totals');
    }
}
