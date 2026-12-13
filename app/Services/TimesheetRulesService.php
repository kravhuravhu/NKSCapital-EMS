<?php

namespace App\Services;

use App\Models\PRTimesheet;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\PSTimesheet;
use App\Models\SystemConfig;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TimesheetRulesService
{
    public function config(?User $user = null): array
    {
        if ($user) {
            return app(TimesheetPolicyService::class)->forUser($user);
        }

        $deadline = SystemConfig::get('timesheet.submission_deadline_day')
            ?? SystemConfig::get('timesheet.deadline_day', 29);

        return [
            'arrangement' => 'permanent',
            'fixed_monthly_hours' => 160.0,
            'daily_regular_hours' => 8.0,
            'max_hours_per_day' => (float) SystemConfig::get('timesheet.max_hours_per_day', 24),
            'allow_future_entries' => filter_var(SystemConfig::get('timesheet.allow_future_entries', false), FILTER_VALIDATE_BOOLEAN),
            'allow_weekend_overtime' => true,
            'allow_wfh' => true,
            'require_overtime_pre_approval' => true,
            'require_weekend_holiday_pre_approval' => true,
            'deadline_day' => max(1, (int) $deadline),
            'close_after_days' => max(0, (int) SystemConfig::get('timesheet.close_after_days', 0)),
        ];
    }

    private function assignedOn(User $user, Project $project, Collection $assignments, Carbon $date): bool
    {
        if ((int) $user->project_id === (int) $project->id && $assignments->isEmpty()) {
            return true;
        }

        if ($user->employee_type === 'ps' && $user->client_id && (int) $project->client_id === (int) $user->client_id) {
            return true;
        }

        return $assignments->contains(function ($a) use ($date) {
            if ($a->assigned_date && $date->lt($a->assigned_date->copy()->startOfDay())) {
                return false;
            }
            return $a->end_date ? $date->lte($a->end_date->copy()->startOfDay()) : (bool) $a->is_active;
        });
    }

    public function lastEntryDate(Carbon $month, ?Carbon $today = null, ?User $user = null): Carbon
    {
        $end = $month->copy()->endOfMonth()->startOfDay();

        if ($this->config($user)['allow_future_entries']) {
            return $end;
        }

        return ($today ?? now())->copy()->startOfDay()->min($end);
    }

    /**
     * Resolve the hour_category of a normalized entry, falling back to is_overtime
     * for legacy rows that predate the hour_category column.
     */
    private function categoryOf(array $entry): string
    {
        $category = $entry['hour_category'] ?? null;

        if ($category !== null) {
            return $category;
        }

        return filter_var($entry['is_overtime'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? 'overtime'
            : 'standard';
    }

    /**
     * @return string[]
     */
    public function problems(User $user, array $entries, ?Carbon $today = null): array
    {
        $cfg = $this->config($user);
        $today = ($today ?? now())->copy()->startOfDay();
        $problems = [];

        $work = array_values(array_filter($entries, fn ($e) => (float) ($e['hours_worked'] ?? 0) > 0));

        if (! $work) {
            return [];
        }

        if (! $cfg['allow_future_entries']) {
            $future = collect($work)
                ->map(fn ($e) => Carbon::parse($e['work_date'])->startOfDay())
                ->filter(fn ($d) => $d->gt($today))
                ->unique(fn ($d) => $d->toDateString())
                ->sortBy(fn ($d) => $d->timestamp)
                ->map(fn ($d) => $d->format('d M Y'))
                ->values();

            if ($future->isNotEmpty()) {
                $problems[] = 'You cannot log hours on future dates (' . $future->take(5)->implode(', ') . '). Add them once the work is done.';
            }
        }

        $problems = array_merge($problems, $this->projectProblems($user, $work));

        $arrangement = $cfg['arrangement'] ?? 'permanent';
        $isFixedHourArrangement = in_array($arrangement, ['permanent', 'client_contractor_160'], true);
        $dailyRegularCap = $isFixedHourArrangement
            ? (float) $cfg['daily_regular_hours']
            : (float) $cfg['max_hours_per_day'];
        $allowWeekend = (bool) ($cfg['allow_weekend_overtime'] ?? true);

        $standardByDay = [];
        $totalByDay = [];
        $overtimeTotal = 0.0;
        $weekendHolidayTotal = 0.0;
        $extraHoursByDate = [];

        $month = Carbon::parse($work[0]['work_date'])->startOfMonth();
        $workingDays = app(WorkingDayService::class);

        foreach ($work as $e) {
            $dateObj = Carbon::parse($e['work_date'])->startOfDay();
            $key = $dateObj->format('Y-m-d');
            $hours = (float) $e['hours_worked'];
            $isWfh = filter_var($e['is_wfh'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $category = $this->categoryOf($e);
            if (in_array($category, ['overtime', 'weekend_holiday'], true)) {
                $extraHoursByDate[$key] = ($extraHoursByDate[$key] ?? 0.0) + $hours;
            }

            if ($isWfh && ! $cfg['allow_wfh']) {
                $msg = 'Work from home is not enabled under your timesheet policy.';
                $problems[$msg] = $msg;
            }

            $isWeekendOrHoliday = $dateObj->isWeekend() || $workingDays->isHoliday($dateObj);

            if ($isWeekendOrHoliday) {
                if ($category !== 'weekend_holiday') {
                    $msg = $dateObj->format('d M Y')
                        . ' is a weekend or public holiday. Enter hours in the Weekend / Public Holiday column.';
                    $problems[$msg] = $msg;
                } elseif (! $allowWeekend) {
                    $msg = $dateObj->format('d M Y') . ' is a weekend and weekend overtime is disabled.';
                    $problems[$msg] = $msg;
                }
            } else {
                // Regular weekday (Mon–Fri, non-holiday)
                if ($category === 'weekend_holiday') {
                    $msg = $dateObj->format('d M Y')
                        . ' is a regular weekday. Use Standard Hours or Overtime instead of the Weekend / Public Holiday column.';
                    $problems[$msg] = $msg;
                }
            }

            $totalByDay[$key] = ($totalByDay[$key] ?? 0.0) + $hours;

            if ($category === 'overtime') {
                $overtimeTotal += $hours;
            } elseif ($category === 'weekend_holiday') {
                $weekendHolidayTotal += $hours;
            } else {
                $standardByDay[$key] = ($standardByDay[$key] ?? 0.0) + $hours;
            }
        }

        ksort($totalByDay);

        // Per-day standard cap: fixed-160 arrangements cap at daily_regular_hours,
        // general contractors can use standard up to max_hours_per_day.
        foreach ($standardByDay as $date => $hours) {
            if ($hours > $dailyRegularCap) {
                $problems[] = $isFixedHourArrangement
                    ? Carbon::parse($date)->format('d M Y')
                        . " has {$hours} standard hours. Standard hours are capped at {$dailyRegularCap} per day; log additional hours as Overtime."
                    : Carbon::parse($date)->format('d M Y')
                        . " has {$hours} standard hours. The most you can log in a day is {$dailyRegularCap}.";
            }
        }

        // Per-day total cap across all categories
        foreach ($totalByDay as $date => $hours) {
            if ($hours > $cfg['max_hours_per_day']) {
                $problems[] = Carbon::parse($date)->format('d M Y')
                    . " has {$hours} hours across your rows. The most you can log in a day is {$cfg['max_hours_per_day']}.";
            }
        }

        $policyService = app(TimesheetPolicyService::class);
        $auth = $policyService->approvedAuthorization($user, $month);

        // Existing monthly approvals have no date breakdown.
        if ($auth && $auth->approved_dates !== null) {
            foreach ($extraHoursByDate as $date => $hours) {
                $approved = (float) ($auth->approved_dates[$date] ?? 0);
                if (round($hours, 2) > $approved) {
                    $label = Carbon::parse($date)->format('d M Y');
                    $problems[] = "Extra hours on {$label} exceed the {$approved} hours approved for that date.";
                }
            }

            if ($auth->project_id && collect($work)->contains(fn ($entry) =>
                in_array($this->categoryOf($entry), ['overtime', 'weekend_holiday'], true)
                && (int) ($entry['project_id'] ?? 0) !== (int) $auth->project_id)) {
                $problems[] = 'Your date-specific approval only covers the selected project.';
            }
        }

        // Monthly overtime cap
        if ($overtimeTotal > 0) {
            if ($cfg['require_overtime_pre_approval'] ?? true) {
                if (! $auth || (float) $auth->approved_hours <= 0) {
                    $problems[] = 'Overtime requires manager pre-approval before you can log overtime hours for ' . $month->format('F Y') . '.';
                } elseif ($overtimeTotal > (float) $auth->approved_hours) {
                    $problems[] = "Overtime hours ({$overtimeTotal}) exceed your pre-approved limit of {$auth->approved_hours} hours for " . $month->format('F Y') . '.';
                }
            } elseif ($auth && $auth->approved_hours !== null && $overtimeTotal > (float) $auth->approved_hours) {
                $problems[] = "Overtime hours ({$overtimeTotal}) exceed your manager-capped limit of {$auth->approved_hours} hours for " . $month->format('F Y') . '.';
            }
        }

        // Monthly weekend / public holiday cap
        if ($weekendHolidayTotal > 0) {
            if ($cfg['require_weekend_holiday_pre_approval'] ?? true) {
                $approvedWeekend = (float) ($auth->weekend_holiday_hours ?? 0);
                if (! $auth || $approvedWeekend <= 0) {
                    $problems[] = 'Weekend and public holiday hours require manager pre-approval before you can log them for ' . $month->format('F Y') . '.';
                } elseif ($weekendHolidayTotal > $approvedWeekend) {
                    $problems[] = "Weekend / public holiday hours ({$weekendHolidayTotal}) exceed your pre-approved limit of {$approvedWeekend} hours for " . $month->format('F Y') . '.';
                }
            }
        }

        return array_values($problems);
    }

    /**
     * Extra checks that only apply at submit time (not on every draft save).
     *
     * For permanent and client-contractor-160 arrangements, the boss's rule is
     * that ordinary hours must reach the 160h target (including approved leave)
     * before weekday overtime is logged against the Overtime column. Enforcing
     * this on every save would block employees early in the month — so it runs
     * here, and PRTimesheetController::submit() calls this method while
     * saveDraft() keeps calling problems().
     *
     * @return string[]
     */
    public function submitProblems(User $user, array $entries, Carbon $month, int $leaveDays, ?Carbon $today = null): array
    {
        $problems = $this->problems($user, $entries, $today);

        $cfg = $this->config($user);
        $arrangement = $cfg['arrangement'] ?? 'permanent';

        if (! in_array($arrangement, ['permanent', 'client_contractor_160'], true)) {
            return $problems;
        }

        $fixedHours = $cfg['fixed_monthly_hours'] ?? null;
        if ($fixedHours === null || $fixedHours <= 0) {
            return $problems;
        }

        $standardTotal = 0.0;
        $overtimeTotal = 0.0;

        foreach ($entries as $e) {
            $hours = (float) ($e['hours_worked'] ?? 0);
            if ($hours <= 0) {
                continue;
            }

            $category = $this->categoryOf($e);

            if ($category === 'standard') {
                $standardTotal += $hours;
            } elseif ($category === 'overtime') {
                $overtimeTotal += $hours;
            }
        }

        if ($overtimeTotal <= 0) {
            return $problems;
        }

        $dailyRegular = (float) $cfg['daily_regular_hours'];
        $effectiveStandard = $standardTotal + ($leaveDays * $dailyRegular);

        if ($effectiveStandard < $fixedHours) {
            $problems[] = 'Ordinary hours must reach '
                . rtrim(rtrim(number_format($fixedHours, 2, '.', ''), '0'), '.')
                . 'h (including approved leave) before logging weekday overtime beyond '
                . rtrim(rtrim(number_format($fixedHours, 2, '.', ''), '0'), '.')
                . 'h. Currently at '
                . rtrim(rtrim(number_format($effectiveStandard, 2, '.', ''), '0'), '.')
                . "h including {$leaveDays} leave " . ($leaveDays === 1 ? 'day' : 'days') . '.';
        }

        return $problems;
    }

    private function projectProblems(User $user, array $work): array
    {
        $ids = collect($work)->pluck('project_id')->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $projects = Project::whereIn('id', $ids)->get()->keyBy('id');
        $assignments = ProjectAssignment::where('user_id', $user->id)->whereIn('project_id', $ids)->get()->groupBy('project_id');
        $problems = [];

        foreach ($work as $e) {
            $project = $projects[$e['project_id'] ?? null] ?? null;

            if (! $project) {
                continue;
            }

            $date = Carbon::parse($e['work_date'])->startOfDay();
            $label = $project->project_code ?: $project->name;
            $when = $date->format('d M Y');

            if (in_array($project->status, ['on_hold', 'archived'], true)) {
                $message = "{$label} is " . str_replace('_', ' ', $project->status) . ' and cannot take new hours.';
            } elseif ($project->start_date && $date->lt(Carbon::parse($project->start_date)->startOfDay())) {
                $message = "{$label} starts on " . Carbon::parse($project->start_date)->format('d M Y') . ", so hours on {$when} are not allowed.";
            } elseif ($project->end_date && $date->gt(Carbon::parse($project->end_date)->startOfDay())) {
                $message = "{$label} ended on " . Carbon::parse($project->end_date)->format('d M Y') . ", so hours on {$when} are not allowed.";
            } elseif (! $this->assignedOn($user, $project, $assignments->get($project->id, collect()), $date)) {
                $message = "You are not assigned to {$label} on {$when}.";
            } else {
                continue;
            }

            $problems[$message] = $message;
        }

        return array_values($problems);
    }

    public function deadline(Carbon $month, ?User $user = null): Carbon
    {
        $start = $month->copy()->startOfMonth();

        return $start->copy()->day(min($this->config($user)['deadline_day'], $start->daysInMonth))->endOfDay();
    }

    public function lateness(Carbon $month, ?Carbon $at = null, ?User $user = null): array
    {
        $at = $at ?? now();
        $deadline = $this->deadline($month, $user);

        if ($at->lte($deadline)) {
            return [false, 0];
        }

        return [true, max(1, (int) $deadline->copy()->startOfDay()->diffInDays($at->copy()->startOfDay()))];
    }

    public function closedReason(Carbon $month, ?Carbon $now = null, ?User $user = null): ?string
    {
        $days = $this->config($user)['close_after_days'];

        if ($days <= 0) {
            return null;
        }

        $closes = $month->copy()->endOfMonth()->addDays($days)->endOfDay();

        if (($now ?? now())->gt($closes)) {
            return $month->format('F Y') . ' closed on ' . $closes->format('d M Y') . '. Ask a director if it needs to be reopened.';
        }

        return null;
    }

    public function reminderStage(Carbon $today, Carbon $month): ?string
    {
        $days = (int) $today->copy()->startOfDay()->diffInDays($this->deadline($month)->startOfDay(), false);

        return match (true) {
            $days >= 1 && $days <= 3 => 'upcoming',
            $days === 0 => 'due',
            $days === -1 => 'late1',
            $days === -3 => 'late3',
            $days === -7 => 'late7',
            default => null,
        };
    }

    public function unsubmittedEmployees(Carbon $month): Collection
    {
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth();

        $done = PRTimesheet::where('month_year', $first->format('Y-m-d'))
            ->whereIn('status', ['pending_l1', 'pending_l2', 'approved'])
            ->pluck('user_id')
            ->merge(
                PSTimesheet::where('month_year', $first->format('Y-m-d'))
                    ->whereIn('status', ['submitted_to_client', 'archived'])
                    ->pluck('user_id')
            )
            ->unique();

        return User::where('is_active', true)
            ->whereIn('employee_type', ['ps', 'pr'])
            ->where(fn ($q) => $q->whereNull('hire_date')->orWhere('hire_date', '<=', $last->toDateString()))
            ->where(fn ($q) => $q->whereNull('termination_date')->orWhere('termination_date', '>=', $first->toDateString()))
            ->whereNotIn('id', $done)
            ->get();
    }
}