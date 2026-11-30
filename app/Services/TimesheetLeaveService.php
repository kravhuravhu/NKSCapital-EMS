<?php

namespace App\Services;

use App\Models\LeaveCalendar;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Single place that decides how leave appears on a timesheet.
 *
 * Leave days are written onto the timesheet as rows with entry_type = 'leave',
 * zero hours and no project, so every existing hours sum stays correct while
 * approvers, the PDF and payroll all see the day as leave instead of a gap.
 */
class TimesheetLeaveService
{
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
            ->filter(fn ($row) => ! $row->leave_date->isWeekend())
            ->keyBy(fn ($row) => $row->leave_date->format('Y-m-d'));
    }

    /** Entries that put hours on a leave day. */
    public function conflicts(User $user, array $entries): array
    {
        $dates = collect($entries)
            ->filter(fn ($e) => (float) ($e['hours_worked'] ?? 0) > 0)
            ->pluck('work_date')
            ->filter()
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return [];
        }

        return LeaveCalendar::where('user_id', $user->id)
            ->whereIn('leave_date', $dates->all())
            ->blocking()
            ->orderBy('leave_date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->leave_date->format('Y-m-d'),
                'leave_type' => $row->leave_type,
                'is_pending_proof' => (bool) $row->is_pending_proof,
                'is_unpaid_conversion' => (bool) $row->is_unpaid_conversion,
            ])
            ->all();
    }

    public function conflictMessage(array $conflicts): string
    {
        $dates = collect($conflicts)
            ->map(fn ($c) => Carbon::parse($c['date'])->format('d M Y'))
            ->implode(', ');

        return "You are on leave on {$dates}. Remove the hours logged on those days.";
    }

    /** Rewrite the leave rows of a timesheet from the leave calendar. Returns how many days. */
    public function syncLeaveRows(Model $timesheet, User $user): int
    {
        $month = Carbon::parse($timesheet->month_year)->startOfMonth();

        $timesheet->details()->where('entry_type', 'leave')->delete();

        $days = $this->leaveDaysForMonth($user, $month);

        foreach ($days as $date => $row) {
            $timesheet->details()->create([
                'entry_type' => 'leave',
                'leave_type' => $row->leave_type,
                'leave_request_id' => $row->leave_request_id,
                'work_date' => $date,
                'project_id' => null,
                'hours_worked' => 0,
                'is_overtime' => false,
                'is_billable' => false,
                'task_description' => self::label(
                    $row->leave_type,
                    (bool) $row->is_pending_proof,
                    (bool) $row->is_unpaid_conversion
                ),
            ]);
        }

        return $days->count();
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
