<?php

namespace App\Services;

use App\Models\OvertimeAuthorization;
use App\Models\SystemConfig;
use App\Models\TimesheetConfig;
use App\Models\User;
use Carbon\Carbon;

class TimesheetPolicyService
{
    /**
     * Resolve effective policy for a user, based on their employee type, service type, and client.
     * Returns an array of policy values, including the timesheet arrangement, fixed monthly hours,
     * daily regular hours, max hours per day, max overtime hours, and whether pre-approval is required for overtime and weekend/holiday work.
     */
    public function forUser(User $user): array
    {
        $cfg = null;

        if (! empty($user->timesheet_config_id)) {
            $cfg = TimesheetConfig::find($user->timesheet_config_id);
        }

        $empType = $user->employee_type ?: 'all';
        $svcType = $user->service_type ?: 'all';
        $clientId = $user->client_id ?: $user->project?->client_id;

        if (! $cfg && $clientId && $svcType === 'contractor') {
            $cfg = TimesheetConfig::where('client_id', $clientId)
                ->whereIn('service_type', ['contractor', 'all'])
                ->orderByRaw("CASE WHEN employee_type = ? THEN 0 ELSE 1 END", [$empType])
                ->first();
        }

        if (! $cfg) {
            foreach ([
                [$empType, $svcType],
                [$empType, 'all'],
                ['all', $svcType],
                ['all', 'all'],
            ] as [$e, $s]) {
                $cfg = TimesheetConfig::whereNull('client_id')
                    ->where('employee_type', $e)
                    ->where('service_type', $s)
                    ->first();
                if ($cfg) {
                    break;
                }
            }
        }

        $arrangement = $cfg?->timesheet_arrangement
            ?? ($svcType === 'contractor' ? 'general_contractor' : 'permanent');

        $fixedMonthly = $cfg?->fixed_monthly_hours !== null
            ? (float) $cfg->fixed_monthly_hours
            : ($arrangement === 'general_contractor' ? null : 160.0);

        $deadline = $cfg?->submission_deadline_day
            ?? SystemConfig::get('timesheet.submission_deadline_day')
            ?? SystemConfig::get('timesheet.deadline_day', 29);

        return [
            'id' => $cfg?->id,
            'label' => $cfg?->label ?? 'Default Policy',
            'arrangement' => $arrangement,
            'fixed_monthly_hours' => $fixedMonthly,
            'daily_regular_hours' => (float) ($cfg?->daily_regular_hours ?? 8.0),
            'max_hours_per_day' => (float) ($cfg?->max_hours_per_day ?? SystemConfig::get('timesheet.max_hours_per_day', 24.0)),
            'max_overtime_hours_monthly' => (float) ($cfg?->max_overtime_hours_monthly ?? SystemConfig::get('timesheet.max_overtime_hours', 15.0)),
            'require_overtime_pre_approval' => (bool) ($cfg?->require_overtime_pre_approval ?? true),
            'require_weekend_holiday_pre_approval' => (bool) ($cfg?->require_weekend_holiday_pre_approval ?? true),
            'allow_wfh' => (bool) ($cfg?->allow_wfh ?? true),
            'allow_future_entries' => (bool) ($cfg?->allow_future_entries ?? filter_var(SystemConfig::get('timesheet.allow_future_entries', false), FILTER_VALIDATE_BOOLEAN)),
            'deadline_day' => max(1, (int) $deadline),
            'close_after_days' => max(0, (int) ($cfg?->close_after_days ?? SystemConfig::get('timesheet.close_after_days', 0))),
        ];
    }

    public function approvedAuthorization(User $user, Carbon $month): ?OvertimeAuthorization
    {
        $rows = OvertimeAuthorization::with('approvedBy:id,first_name,last_name')
            ->where('user_id', $user->id)
            ->where('month_year', $month->copy()->startOfMonth()->format('Y-m-d'))
            ->where('status', 'approved')
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        // Return a detached summary. Individual decisions remain available in records.
        $summary = clone $rows->first();
        $summary->regular_hours_cap = $rows->first(fn ($row) => $row->regular_hours_cap !== null)?->regular_hours_cap;
        $budget = OvertimeBudget::byDate($rows);
        if ($budget) {
            $summary->approved_dates = array_map('array_sum', $budget);
            $summary->project_hours_by_date = $budget;
            $summary->approved_hours = $rows->sum('approved_hours');
            $summary->weekend_holiday_hours = $rows->sum('weekend_holiday_hours');
        } elseif ($legacy = $rows->firstWhere('approved_dates', '===', null)) {
            $summary->approved_dates = null;
            $summary->approved_hours = $legacy->approved_hours;
            $summary->weekend_holiday_hours = $legacy->weekend_holiday_hours;
        }
        if ($rows->count() > 1) {
            $summary->project_id = null;
        }

        return $summary;
    }

    /**
     * Monthly caps:
     * - Permanent / Client Contractor (160h fixed): only unpaid working days reduce the regular cap
     * - General Independent Contractor: actual contracted hours (no 160h cap unless manager sets regular_hours_cap)
     * - Overtime & Weekend/Public Holiday: governed by manager pre-approval & cap
     */
    public function limitsFor(User $user, Carbon $month, int $leaveDays): array
    {
        $policy = $this->forUser($user);
        $auth = $this->approvedAuthorization($user, $month);

        if ($policy['fixed_monthly_hours'] !== null) {
            $days = app(TimesheetLeaveService::class)->leaveDaysForMonth($user, $month);
            $regularCap = UnpaidLeaveHours::target($policy, UnpaidLeaveHours::days($days));
        } else {
            // General Independent Contractor: actual hours worked (bounded only by workable days * 24h or manager cap)
            $regularCap = null;
        }

        if ($auth && $auth->regular_hours_cap !== null) {
            $regularCap = $regularCap !== null
                ? min($regularCap, (float) $auth->regular_hours_cap)
                : (float) $auth->regular_hours_cap;
        }

        $overtimeCap = $policy['require_overtime_pre_approval']
            ? ($auth ? (float) ($auth->approved_hours ?? 0) : 0.0)
            : ($auth && $auth->approved_hours !== null ? (float) $auth->approved_hours : $policy['max_overtime_hours_monthly']);

        $weekendHolidayCap = $policy['require_weekend_holiday_pre_approval']
            ? ($auth ? (float) ($auth->weekend_holiday_hours ?? 0) : 0.0)
            : ($auth && $auth->weekend_holiday_hours !== null ? (float) $auth->weekend_holiday_hours : 100.0);

        return [
            'regular' => $regularCap !== null ? round(max(0, $regularCap), 2) : null,
            'overtime' => round(max(0, $overtimeCap), 2),
            'weekend_holiday' => round(max(0, $weekendHolidayCap), 2),
            'authorization' => $auth,
            'policy' => $policy,
        ];
    }
}