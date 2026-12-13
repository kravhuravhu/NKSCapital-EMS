<?php

namespace App\Services;

use App\Models\LeaveCalendar;
use App\Models\LeaveConfig;
use App\Models\Notification;
use App\Models\PRTimesheet;
use App\Models\PSTimesheet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Single place that decides how leave appears on a timesheet.
 *
 * Leave days are written onto the timesheet as rows with entry_type = 'leave',
 * no project and optionally credited standard hours under the leave policy.
 */
class TimesheetLeaveService
{
    private function days(): WorkingDayService
    {
        return app(WorkingDayService::class);
    }

    public static function label(string $type, bool $pendingProof = false, bool $unpaidConversion = false): string
    {
        $label = 'On leave (' . ucfirst($type) . ')';

        if ($unpaidConversion) {
            $label .= ' - converted to unpaid';
        } elseif ($pendingProof) {
            $label .= ' - proof pending';
        }

        return $label;
    }

    /** Blocking leave days for the month (weekdays only), keyed by Y-m-d. */
    public function leaveDaysForMonth(User|int $user, Carbon $month): Collection
    {
        $userId = $user instanceof User ? $user->id : $user;

        return LeaveCalendar::where('user_id', $userId)
            ->whereBetween('leave_date', [
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ])
            ->blocking()
            ->orderBy('leave_date')
            ->get()
            ->filter(fn ($row) => $this->days()->isWorkingDay($row->leave_date))
            ->keyBy(fn ($row) => $row->leave_date->format('Y-m-d'));
    }

    /** Entries that put hours on a leave day. */
    public function conflicts(User $user, array $entries): array
    {
        $hoursByDate = collect($entries)
            ->filter(fn ($e) => (float) ($e['hours_worked'] ?? 0) > 0 && !empty($e['work_date']))
            ->groupBy(fn ($e) => Carbon::parse($e['work_date'])->toDateString())
            ->map(fn ($rows) => $rows->sum(fn ($r) => (float) $r['hours_worked']));

        if ($hoursByDate->isEmpty()) {
            return [];
        }

        return LeaveCalendar::where('user_id', $user->id)
            ->whereIn('leave_date', $hoursByDate->keys()->all())
            ->blocking()
            ->orderBy('leave_date')
            ->get()
            ->filter(function ($row) use ($hoursByDate) {
                $logged = (float) ($hoursByDate[$row->leave_date->format('Y-m-d')] ?? 0);
                return $row->is_half_day ? ($logged > 4.0) : ($logged > 0);
            })
            ->map(fn ($row) => [
                'date' => $row->leave_date->format('Y-m-d'),
                'leave_type' => $row->leave_type,
                'is_half_day' => (bool) $row->is_half_day,
                'is_pending_proof' => (bool) $row->is_pending_proof,
                'is_unpaid_conversion' => (bool) $row->is_unpaid_conversion,
            ])
            ->values()
            ->all();
    }

    public function conflictMessage(array $conflicts): string
    {
        $dates = collect($conflicts)
            ->map(fn ($c) => Carbon::parse($c['date'])->format('d M Y'))
            ->implode(', ');

        return "You are on leave on {$dates}. Remove the hours logged on those days.";
    }

    public function standardHourCredits(User $user, Collection $days): array
    {
        $configs = LeaveConfig::whereIn('leave_type', $days->pluck('leave_type')->unique())
            ->get()->keyBy('leave_type');
        $daily = (float) app(TimesheetPolicyService::class)->forUser($user)['daily_regular_hours'];
        $credits = [];

        foreach ($days as $row) {
            $config = $configs->get($row->leave_type);
            if ($config?->auto_add_standard_hours
                && in_array($user->service_type, $config->standard_hours_service_types ?? ['permanent'], true)
                && $row->is_approved && ! $row->is_pending_proof && ! $row->is_unpaid_conversion
                && $row->leave_type !== 'unpaid' && $this->days()->isWorkingDay($row->leave_date)) {
                $credits[$row->leave_date->toDateString()] = round($daily * ($row->is_half_day ? 0.5 : 1), 2);
            }
        }

        return $credits;
    }

    /** Rewrite the leave rows of a timesheet from the leave calendar. Returns how many days. */
    public function syncLeaveRows(Model $timesheet, User $user): int
    {
        $month = Carbon::parse($timesheet->month_year)->startOfMonth();

        $timesheet->details()->whereIn('entry_type', ['leave', 'holiday'])->delete();

        $days = $this->leaveDaysForMonth($user, $month);
        $credits = $this->standardHourCredits($user, $days);

        foreach ($days as $date => $row) {
            $timesheet->details()->create([
                'entry_type' => 'leave',
                'leave_type' => $row->leave_type,
                'leave_request_id' => $row->leave_request_id,
                'work_date' => $date,
                'project_id' => null,
                'hours_worked' => $credits[$date] ?? 0,
                'is_overtime' => false,
                'is_billable' => false,
                'hour_category' => 'standard',
                'is_wfh' => false,
                'task_description'  => self::label(
                    $row->leave_type,
                    (bool) $row->is_pending_proof,
                    (bool) $row->is_unpaid_conversion
                ),
            ]);
        }

        $busyDates = $timesheet->details()
            ->where('entry_type', 'work')
            ->pluck('work_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->all();

        // Public holidays are listed too, so a date is never silently missing from the sheet
        foreach ($this->days()->weekdayHolidaysBetween($month->copy()->startOfMonth(), $month->copy()->endOfMonth()) as $date => $name) {
            if (in_array($date, $busyDates, true)) {
                continue;
            }

            $timesheet->details()->create([
                'entry_type' => 'holiday',
                'work_date' => $date,
                'project_id' => null,
                'hours_worked' => 0,
                'is_overtime' => false,
                'is_billable' => false,
                'hour_category' => 'standard',
                'is_wfh' => false,
                'task_description' => 'Public holiday: ' . $name,
            ]);
        }

        if ($timesheet instanceof PRTimesheet) {
            $timesheet->total_regular_hours = $timesheet->details()
                ->whereIn('entry_type', ['work', 'leave'])->where('hour_category', 'standard')->sum('hours_worked');
        } else {
            $timesheet->total_hours = $timesheet->details()->sum('hours_worked');
        }
        $timesheet->save();

        return $days->count();
    }

    /**
     * A leave was approved, partly approved, or cancelled. Bring the employee's
     * editable timesheets in line and report what could not be fixed automatically.
     *
     * @return array{conflicts: array, stale: array}
     */
    public function refreshForLeaveChange(User $employee, Carbon $start, Carbon $end): array
    {
        $impact = ['conflicts' => [], 'stale' => []];

        for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonth()) {
            $first = $month->format('Y-m-d');
            $label = $month->format('F Y');

            $pr = PRTimesheet::where('user_id', $employee->id)->where('month_year', $first)->first();

            if ($pr && in_array($pr->status, ['draft', 'rejected'], true)) {
                $this->syncLeaveRows($pr, $employee);
                $impact['conflicts'] = array_merge($impact['conflicts'], $this->workOnLeaveDates($pr, $employee, $month));
            } elseif ($pr && in_array($pr->status, ['pending_l1', 'pending_l2'], true)) {
                $impact['stale'][] = $label . ' (recall it, then submit again)';
            }

            $ps = PSTimesheet::where('user_id', $employee->id)->where('month_year', $first)->first();

            if ($ps && in_array($ps->status, ['draft', 'template_generated'], true)) {
                $this->syncLeaveRows($ps, $employee);
                $impact['conflicts'] = array_merge($impact['conflicts'], $this->workOnLeaveDates($ps, $employee, $month));

                if ($ps->status === 'template_generated') {
                    $impact['stale'][] = $label . ' (generate the client template again)';
                }
            }
        }

        $impact['conflicts'] = array_values(array_unique($impact['conflicts']));

        return $impact;
    }

    private function workOnLeaveDates(Model $timesheet, User $employee, Carbon $month): array
    {
        $leaveDates = $this->leaveDaysForMonth($employee, $month)->keys()->all();

        if (! $leaveDates) {
            return [];
        }

        return $timesheet->details()
            ->where('entry_type', 'work')
            ->where('hours_worked', '>', 0)
            ->whereIn('work_date', $leaveDates)
            ->get()
            ->map(fn ($d) => $d->work_date->format('d M Y'))
            ->all();
    }

    public function notifyImpact(User $employee, array $impact): void
    {
        if ($impact['conflicts']) {
            Notification::create([
                'user_id' => $employee->id,
                'type' => 'TIMESHEET_LEAVE_CONFLICT',
                'title' => 'Timesheet needs attention',
                'message' => 'Your leave now covers ' . implode(', ', $impact['conflicts'])
                    . ', but your timesheet has hours logged on those days. Clear them before you submit.',
            ]);
        }

        if ($impact['stale']) {
            Notification::create([
                'user_id' => $employee->id,
                'type' => 'TIMESHEET_LEAVE_STALE',
                'title' => 'Timesheet out of date',
                'message' => 'A leave change affects: ' . implode('; ', $impact['stale']) . '.',
            ]);
        }
    }

    /** Weekdays that are not public holidays. */
    public function workingDaysInMonth(Carbon $month): int
    {
        return $this->days()->workingDaysInMonth($month);
    }

    public function weekdaysInMonth(Carbon $month): int
    {
        $cursor = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $count = 0;

        while ($cursor->lte($end)) {
            if (! $cursor->isWeekend()) {
                $count++;
            }
            $cursor->addDay();
        }

        return $count;
    }
}