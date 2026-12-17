<?php

namespace App\Services;

final class TimesheetPresentation
{
    /** Also handles older signed records whose level timestamp was stored in UTC. */
    public static function approvalTime(array $sheet, string $level, string $zone): ?\DateTimeImmutable
    {
        $final = strtolower($sheet['final_approval_level'] ?? '') === $level;
        $snapshot = $final ? ($sheet['final_approved_at'] ?? null) : null;
        $value = $snapshot ?: ($sheet[$level === 'l1' ? 'level1_approved_at' : 'level2_approved_at'] ?? null);
        if (!$value) {
            return null;
        }

        $local = new \DateTimeZone($zone);
        return (new \DateTimeImmutable($value, $snapshot ? new \DateTimeZone('UTC') : $local))->setTimezone($local);
    }

    private static function coversDate(array $project, string $date): bool
    {
        return $date !== ''
            && (empty($project['start_date']) || $date >= $project['start_date'])
            && (empty($project['end_date']) || $date <= $project['end_date'])
            && (empty($project['assigned_date']) || $date >= $project['assigned_date'])
            && (empty($project['assigned_until']) || $date <= $project['assigned_until']);
    }

    /** Keep every eligible choice in API order, including overlapping assignments. */
    public static function projectsForDate(array $projects, string $date): array
    {
        return array_values(array_filter($projects, static fn (array $project): bool =>
            self::coversDate($project, $date)
        ));
    }

    /** Never silently transfer entered hours to a different project. */
    public static function selectionForDate(array $projects, string $date, int|string|null $selected): int|string|null
    {
        if ($selected === 'other' || !$selected) {
            return $selected;
        }

        $choices = self::projectsForDate($projects, $date);
        foreach ($choices as $choice) {
            if ((string) $choice['id'] === (string) $selected) {
                return $selected;
            }
        }

        return $choices === [] ? 'other' : '';
    }

    /** Pick an eligible default without widening a project-specific approval. */
    public static function projectForDate(array $projects, string $date, int $scope = 0): int|string|null
    {
        foreach ($projects as $project) {
            if ($scope && (int) $project['id'] !== $scope) {
                continue;
            }
            if (self::coversDate($project, $date)) {
                return $project['id'];
            }
        }

        return $scope ? null : 'other';
    }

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
