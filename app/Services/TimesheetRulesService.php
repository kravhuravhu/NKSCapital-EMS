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

/**
 * Rules that keep a timesheet honest. All limits live in system_configs so they can be
 * changed without a deploy; the defaults below apply when a key is not set.
 *
 *   timesheet.max_hours_per_day            12     most hours across all rows for one day (BCEA ceiling)
 *   timesheet.allow_future_entries         false  hours on dates after today
 *   timesheet.submission_deadline_day      29     day of month a timesheet is due (capped at month end)
 *   timesheet.close_after_days             0      days after month end when the month locks (0 = never)
 */
class TimesheetRulesService
{
    public function config(): array
    {
        $deadline = SystemConfig::get('timesheet.submission_deadline_day')
            ?? SystemConfig::get('timesheet.deadline_day', 29);

        return [
            'max_hours_per_day' => (float) SystemConfig::get('timesheet.max_hours_per_day', 12),
            'allow_future_entries' => filter_var(SystemConfig::get('timesheet.allow_future_entries', false), FILTER_VALIDATE_BOOLEAN),
            'deadline_day' => max(1, (int) $deadline),
            'close_after_days' => max(0, (int) SystemConfig::get('timesheet.close_after_days', 0)),
        ];
    }

    private function assignedOn(User $user, Project $project, Collection $assignments, Carbon $date): bool
    {
        if ((int) $user->project_id === (int) $project->id) {
            return true;
        }

        // PS employees assigned to a client may log against that client's projects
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

    /** The latest date an entry may carry: today, unless future entries are allowed. */
    public function lastEntryDate(Carbon $month, ?Carbon $today = null): Carbon
    {
        $end = $month->copy()->endOfMonth()->startOfDay();

        if ($this->config()['allow_future_entries']) {
            return $end;
        }

        return ($today ?? now())->copy()->startOfDay()->min($end);
    }

    /**
     * Everything wrong with these rows, as readable sentences. Empty means acceptable.
     * Rows with no hours are ignored.
     *
     * @return string[]
     */
    public function problems(User $user, array $entries, ?Carbon $today = null): array
    {
        $cfg = $this->config();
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

        $perDay = [];
        foreach ($work as $e) {
            $key = Carbon::parse($e['work_date'])->format('Y-m-d');
            $perDay[$key] = ($perDay[$key] ?? 0) + (float) $e['hours_worked'];
        }

        ksort($perDay);

        foreach ($perDay as $date => $hours) {
            if ($hours > $cfg['max_hours_per_day']) {
                $problems[] = Carbon::parse($date)->format('d M Y') . " has {$hours} hours across your rows. The most you can log in a day is {$cfg['max_hours_per_day']}.";
            }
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
                continue; // the exists rule reports unknown projects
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

    /** End of the day the timesheet for this month is due. */
    public function deadline(Carbon $month): Carbon
    {
        $start = $month->copy()->startOfMonth();

        return $start->copy()->day(min($this->config()['deadline_day'], $start->daysInMonth))->endOfDay();
    }

    /** @return array{0: bool, 1: int} [late, whole days late] */
    public function lateness(Carbon $month, ?Carbon $at = null): array
    {
        $at = $at ?? now();
        $deadline = $this->deadline($month);

        if ($at->lte($deadline)) {
            return [false, 0];
        }

        return [true, max(1, (int) $deadline->copy()->startOfDay()->diffInDays($at->copy()->startOfDay()))];
    }

    /** Why the month can no longer be changed, or null while it is open. */
    public function closedReason(Carbon $month, ?Carbon $now = null): ?string
    {
        $days = $this->config()['close_after_days'];

        if ($days <= 0) {
            return null;
        }

        $closes = $month->copy()->endOfMonth()->addDays($days)->endOfDay();

        if (($now ?? now())->gt($closes)) {
            return $month->format('F Y') . ' closed on ' . $closes->format('d M Y') . '. Ask a director if it needs to be reopened.';
        }

        return null;
    }

    /** Which reminder, if any, is due today for the month's deadline. */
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

    /** Active employees who worked that month and have not got a timesheet in the approval chain yet. */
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
