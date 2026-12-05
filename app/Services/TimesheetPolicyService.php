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
     * Resolve the effective policy for a user:
     * exact (employee_type, service_type) -> (employee_type, all) -> (all, service_type) -> (all, all) -> defaults.
     */
    public function forUser(User $user): array
    {
        $empType = $user->employee_type ?: 'all';
        $svcType = $user->service_type ?: 'all';

        $candidates = [
            [$empType, $svcType],
            [$empType, 'all'],
            ['all', $svcType],
            ['all', 'all'],
        ];

        $cfg = null;
        foreach ($candidates as [$e, $s]) {
            $cfg = TimesheetConfig::where('employee_type', $e)
                ->where('service_type', $s)
                ->first();
            if ($cfg) {
                break;
            }
        }

        $deadline = $cfg?->submission_deadline_day
            ?? SystemConfig::get('timesheet.submission_deadline_day')
            ?? SystemConfig::get('timesheet.deadline_day', 29);

        return [
            'label' => $cfg?->label ?? 'Default Policy',
            'daily_regular_hours' => (float) ($cfg?->daily_regular_hours ?? 8.0),
            'max_hours_per_day' => (float) ($cfg?->max_hours_per_day ?? SystemConfig::get('timesheet.max_hours_per_day', 24.0)),
            'max_regular_hours_monthly' => $cfg?->max_regular_hours_monthly !== null
                ? (float) $cfg->max_regular_hours_monthly
                : (SystemConfig::get('timesheet.max_regular_hours') !== null ? (float) SystemConfig::get('timesheet.max_regular_hours') : null),
            'max_overtime_hours_monthly' => (float) ($cfg?->max_overtime_hours_monthly ?? SystemConfig::get('timesheet.max_overtime_hours', 15.0)),
            'require_overtime_pre_approval' => (bool) ($cfg?->require_overtime_pre_approval ?? true),
            'allow_weekend_overtime' => (bool) ($cfg?->allow_weekend_overtime ?? true),
            'allow_wfh' => (bool) ($cfg?->allow_wfh ?? true),
            'allow_future_entries' => (bool) ($cfg?->allow_future_entries ?? filter_var(SystemConfig::get('timesheet.allow_future_entries', false), FILTER_VALIDATE_BOOLEAN)),
            'deadline_day' => max(1, (int) $deadline),
            'close_after_days' => max(0, (int) ($cfg?->close_after_days ?? SystemConfig::get('timesheet.close_after_days', 0))),
        ];
    }

    /**
     * Get the active/latest approved overtime authorization (and optional regular cap)
     * for an employee in a given month.
     */
    public function approvedAuthorization(User $user, Carbon $month): ?OvertimeAuthorization
    {
        return OvertimeAuthorization::with('approvedBy:id,first_name,last_name')
            ->where('user_id', $user->id)
            ->where('month_year', $month->copy()->startOfMonth()->format('Y-m-d'))
            ->where('status', 'approved')
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->first();
    }

    public function pendingAuthorization(User $user, Carbon $month): ?OvertimeAuthorization
    {
        return OvertimeAuthorization::where('user_id', $user->id)
            ->where('month_year', $month->copy()->startOfMonth()->format('Y-m-d'))
            ->where('status', 'pending')
            ->latest('id')
            ->first();
    }

    /**
     * Monthly regular and overtime limits taking into account policy, working days minus leave,
     * and any manager/admin per-employee pre-approval or cap.
     */
    public function limitsFor(User $user, Carbon $month, int $leaveDays): array
    {
        $policy = $this->forUser($user);
        $auth = $this->approvedAuthorization($user, $month);

        $workingDays = max(0, app(TimesheetLeaveService::class)->workingDaysInMonth($month) - $leaveDays);
        $leaveAdjustedRegular = round($workingDays * $policy['daily_regular_hours'], 2);

        $regularCap = $policy['max_regular_hours_monthly'] !== null
            ? min($policy['max_regular_hours_monthly'], $leaveAdjustedRegular)
            : $leaveAdjustedRegular;

        if ($auth && $auth->regular_hours_cap !== null) {
            $regularCap = min($regularCap, (float) $auth->regular_hours_cap);
        }

        if ($policy['require_overtime_pre_approval']) {
            $overtimeCap = $auth ? (float) $auth->approved_hours : 0.0;
        } else {
            $overtimeCap = $auth && $auth->approved_hours !== null
                ? (float) $auth->approved_hours
                : $policy['max_overtime_hours_monthly'];
        }

        return [
            'regular' => round(max(0, $regularCap), 2),
            'overtime' => round(max(0, $overtimeCap), 2),
            'authorization' => $auth,
            'policy' => $policy,
        ];
    }
}