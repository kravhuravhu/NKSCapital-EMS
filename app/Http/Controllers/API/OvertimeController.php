<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\LeaveCalendar;
use App\Models\OvertimeAuthorization;
use App\Models\User;
use App\Services\AuditService;
use App\Services\TimesheetPolicyService;
use App\Services\WorkingDayService;
use App\Support\Access;
use App\Support\RoleCheck;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class OvertimeController extends Controller
{
    /** Return hours keyed by date and totals by timesheet category. */
    private function dateHours(Request $request, User $employee, Carbon $month, bool $required): array
    {
        $validator = Validator::make($request->all(), [
            'dates' => ($required ? 'required' : 'nullable') . '|array|max:31',
            'dates.*.date' => 'required|date_format:Y-m-d|distinct',
            'dates.*.hours' => 'required|numeric|min:0.5|max:24|decimal:0,2',
        ]);

        if ($validator->fails()) {
            $this->invalidDates($validator->errors()->first());
        }

        $calendar = app(WorkingDayService::class);
        $dates = [];
        $overtime = 0.0;
        $weekendHoliday = 0.0;
        $blocked = LeaveCalendar::where('user_id', $employee->id)
            ->whereIn('leave_date', collect($request->input('dates') ?? [])->pluck('date')->all())
            ->blocking()->pluck('leave_date')->map(fn ($date) => Carbon::parse($date)->toDateString())->all();

        foreach ($request->input('dates') ?? [] as $entry) {
            $date = Carbon::parse($entry['date']);
            if (! $date->isSameMonth($month)) {
                $this->invalidDates('Each requested or approved date must be in ' . $month->format('F Y') . '.');
            }
            if (in_array($entry['date'], $blocked, true)) {
                $this->invalidDates('Leave is recorded on ' . $date->format('d M Y') . '. Resolve the leave before authorizing extra hours on this date.');
            }

            $hours = (float) $entry['hours'];
            $dates[$entry['date']] = $hours;
            if ($calendar->isWorkingDay($date)) {
                $overtime += $hours;
            } else {
                $weekendHoliday += $hours;
            }
        }

        if ($overtime > 200) {
            $this->invalidDates('Weekday overtime cannot exceed 200 hours in the month.');
        }

        ksort($dates);

        return [$dates, round($overtime, 2), round($weekendHoliday, 2)];
    }

    private function invalidDates(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'message' => $message,
            'errors' => ['dates' => [$message]],
        ], 422));
    }

    public function my(Request $request, TimesheetPolicyService $policyService)
    {
        $user = Auth::user();
        $month = $request->filled('month_year')
            ? Carbon::parse(strlen($request->month_year) === 7 ? $request->month_year . '-01' : $request->month_year)->startOfMonth()
            : now()->startOfMonth();

        $records = OvertimeAuthorization::with([
            'project:id,name,project_code',
            'approvedBy:id,first_name,last_name',
        ])
            ->where('user_id', $user->id)
            ->where('month_year', $month->format('Y-m-d'))
            ->orderByDesc('id')
            ->get();

        $policy = $policyService->forUser($user);
        $active = $policyService->approvedAuthorization($user, $month);

        return response()->json([
            'status' => 'success',
            'data' => [
                'month_year' => $month->format('Y-m-d'),
                'policy' => $policy,
                'active_authorization' => $active,
                'records' => $records,
            ],
        ], 200);
    }

    public function requestOvertime(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'month_year' => 'required|date',
            'project_id' => 'nullable|exists:projects,id',
            'reason' => 'required|string|min:5|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $month = Carbon::parse($request->month_year)->startOfMonth();
        [$dates, $overtime, $weekendHoliday] = $this->dateHours($request, $user, $month, true);

        $row = DB::transaction(function () use ($user, $month, $request, $dates, $overtime) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existingPending = OvertimeAuthorization::where('user_id', $user->id)
                ->where('month_year', $month->toDateString())
                ->where('status', 'pending')->exists();

            if ($existingPending) {
                $this->invalidDates('You already have a pending overtime request for ' . $month->format('F Y') . '.');
            }

            return OvertimeAuthorization::create([
                'user_id' => $user->id,
                'month_year' => $month->toDateString(),
                'project_id' => $request->project_id ?: null,
                'requested_hours' => $overtime,
                'requested_dates' => $dates,
                'status' => 'pending',
                'reason' => $request->reason,
                'requested_by' => $user->id,
            ]);
        });

        $approverId = $user->project?->project_manager_id
            ?: $user->manager_id
            ?: User::whereIn('role', ['director', 'operational_manager'])->where('is_active', true)->where('id', '!=', $user->id)->value('id');

        if ($approverId && (int) $approverId !== (int) $user->id) {
            Notification::create([
                'user_id' => $approverId,
                'type' => 'OVERTIME_REQUESTED',
                'title' => 'Overtime Pre-Approval Requested',
                'message' => "{$user->full_name} requested pre-approval for {$overtime}h weekday overtime and {$weekendHoliday}h weekend / holiday work for {$month->format('F Y')}.",
                'reference_id' => $row->id,
                'reference_type' => OvertimeAuthorization::class,
                'category' => 'timesheet',
            ]);
        }

        AuditService::log(
            action: 'OVERTIME_PREAPPROVAL_REQUESTED',
            tableName: 'overtime_authorizations',
            recordId: $row->id,
            newValues: $row->toArray(),
            logType: 'info'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Overtime pre-approval request sent to your manager.',
            'data' => $row,
        ], 201);
    }

    public function cancel($id)
    {
        $user = Auth::user();
        $row = OvertimeAuthorization::where('user_id', $user->id)->findOrFail($id);

        if (! OvertimeAuthorization::whereKey($row->id)->where('status', 'pending')->delete()) {
            return response()->json(['status' => 'error', 'message' => 'Only pending requests can be cancelled.'], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'Overtime request cancelled.'], 200);
    }

    public function team(Request $request)
    {
        $actor = Auth::user();
        if (!RoleCheck::has($actor, ['manager', 'director', 'operational_manager', 'admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $query = OvertimeAuthorization::with([
            'user:id,first_name,last_name,employee_number,department,employee_type,service_type',
            'project:id,name,project_code',
            'approvedBy:id,first_name,last_name',
        ]);

        Access::scopeToTeam($query, $actor, 'timesheet');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('month_year')) {
            $month = Carbon::parse(strlen($request->month_year) === 7 ? $request->month_year . '-01' : $request->month_year)->startOfMonth();
            $query->where('month_year', $month->format('Y-m-d'));
        }

        $rows = $query->orderByRaw("FIELD(status, 'pending', 'approved', 'rejected', 'revoked')")
            ->orderByDesc('created_at')
            ->paginate($request->per_page ?? 25);

        return response()->json(['status' => 'success', 'data' => $rows], 200);
    }

    public function approve(Request $request)
    {
        $actor = Auth::user();
        if (!RoleCheck::has($actor, ['manager', 'director', 'operational_manager', 'admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'authorization_id' => 'required|exists:overtime_authorizations,id',
            'regular_hours_cap' => 'nullable|numeric|min:0|max:744',
            'comment' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $row = OvertimeAuthorization::findOrFail($request->authorization_id);

        if (!Access::canManageEmployee($actor, $row->user_id, 'timesheet')) {
            return response()->json(['status' => 'error', 'message' => 'This employee is not in your team, or you are trying to decide your own request.'], 403);
        }

        [$dates, $overtime, $weekendHoliday] = $this->dateHours($request, $row->user, $row->month_year, $row->status === 'pending' || ! $request->filled('regular_hours_cap'));

        DB::transaction(function () use (&$row, $request, $actor, $dates, $overtime, $weekendHoliday) {
            User::whereKey($row->user_id)->lockForUpdate()->firstOrFail();
            $row = OvertimeAuthorization::lockForUpdate()->findOrFail($row->id);
            if (! in_array($row->status, ['pending', 'approved'], true)) {
                $this->invalidDates('Only pending or approved authorizations can be updated.');
            }

            OvertimeAuthorization::where('user_id', $row->user_id)
                ->where('month_year', $row->month_year->toDateString())
                ->where('id', '!=', $row->id)
                ->where('status', 'approved')
                ->update(['status' => 'revoked', 'manager_comment' => 'Superseded by newer approval']);

            $row->update([
                'approved_dates' => $dates,
                'approved_hours' => $overtime,
                'weekend_holiday_hours' => $weekendHoliday,
                'regular_hours_cap' => $request->input('regular_hours_cap'),
                'status' => 'approved',
                'manager_comment' => $request->comment,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
        });

        Notification::create([
            'user_id' => $row->user_id,
            'type' => 'OVERTIME_APPROVED',
            'title' => 'Overtime Pre-Approved',
            'message' => "{$actor->full_name} pre-approved up to {$row->approved_hours}h overtime"
                . ((float) $row->weekend_holiday_hours > 0 ? " and {$row->weekend_holiday_hours}h weekend / public holiday time" : '')
                . " for {$row->month_year->format('F Y')}.",
            'reference_id' => $row->id,
            'reference_type' => OvertimeAuthorization::class,
            'category' => 'timesheet',
        ]);

        AuditService::log(
            action: 'OVERTIME_PREAPPROVAL_APPROVED',
            tableName: 'overtime_authorizations',
            recordId: $row->id,
            newValues: [
                'approved_hours' => $row->approved_hours,
                'approved_dates' => $row->approved_dates,
                'weekend_holiday_hours' => $row->weekend_holiday_hours,
                'regular_hours_cap' => $row->regular_hours_cap,
                'approved_by' => $actor->id,
            ],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Overtime pre-approved.',
            'data' => $row->fresh(['user:id,first_name,last_name', 'approvedBy:id,first_name,last_name']),
        ], 200);
    }

    public function reject(Request $request)
    {
        $actor = Auth::user();
        if (!RoleCheck::has($actor, ['manager', 'director', 'operational_manager', 'admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'authorization_id' => 'required|exists:overtime_authorizations,id',
            'comment' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $row = OvertimeAuthorization::findOrFail($request->authorization_id);

        if (!Access::canManageEmployee($actor, $row->user_id, 'timesheet')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized for this employee.'], 403);
        }

        $updated = OvertimeAuthorization::whereKey($row->id)->where('status', 'pending')->update([
            'status' => 'rejected',
            'manager_comment' => $request->comment,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);
        if (! $updated) {
            return response()->json(['status' => 'error', 'message' => 'Only pending requests can be declined.'], 422);
        }
        $row->refresh();

        Notification::create([
            'user_id' => $row->user_id,
            'type' => 'OVERTIME_REJECTED',
            'title' => 'Overtime Request Declined',
            'message' => "{$actor->full_name} declined your overtime request for {$row->month_year->format('F Y')}: {$request->comment}",
            'reference_id' => $row->id,
            'reference_type' => OvertimeAuthorization::class,
            'category' => 'timesheet',
        ]);

        AuditService::log(
            action: 'OVERTIME_PREAPPROVAL_REJECTED',
            tableName: 'overtime_authorizations',
            recordId: $row->id,
            newValues: ['reason' => $request->comment],
            logType: 'warning'
        );

        return response()->json(['status' => 'success', 'message' => 'Overtime request declined.', 'data' => $row], 200);
    }

    /**
     * Manager/Admin proactively grants or caps hours for an employee for a month.
     */
    public function grant(Request $request)
    {
        $actor = Auth::user();
        if (!RoleCheck::has($actor, ['manager', 'director', 'operational_manager', 'admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'month_year' => 'required|date',
            'regular_hours_cap' => 'nullable|numeric|min:0|max:744',
            'project_id' => 'nullable|exists:projects,id',
            'comment' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        if (!Access::canManageEmployee($actor, (int) $request->user_id, 'timesheet')) {
            return response()->json(['status' => 'error', 'message' => 'This employee is not in your team, or you cannot cap yourself.'], 403);
        }

        $month = Carbon::parse($request->month_year)->startOfMonth();

        $employee = User::findOrFail($request->user_id);
        [$dates, $overtime, $weekendHoliday] = $this->dateHours($request, $employee, $month, ! $request->filled('regular_hours_cap'));

        $row = DB::transaction(function () use ($request, $employee, $month, $actor, $dates, $overtime, $weekendHoliday) {
            User::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            OvertimeAuthorization::where('user_id', $employee->id)
                ->where('month_year', $month->toDateString())
                ->whereIn('status', ['pending', 'approved'])
                ->update(['status' => 'revoked', 'manager_comment' => 'Replaced by updated manager cap']);

            return OvertimeAuthorization::create([
                'user_id' => $employee->id,
                'month_year' => $month->toDateString(),
                'project_id' => $request->project_id ?: null,
                'requested_hours' => $overtime,
                'approved_hours' => $overtime,
                'weekend_holiday_hours' => $weekendHoliday,
                'approved_dates' => $dates,
                'regular_hours_cap' => $request->input('regular_hours_cap'),
                'status' => 'approved',
                'reason' => $request->comment ?: 'Set by manager',
                'manager_comment' => $request->comment,
                'requested_by' => $actor->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
        });

        Notification::create([
            'user_id' => $row->user_id,
            'type' => 'OVERTIME_APPROVED',
            'title' => 'Monthly Hours Cap Updated',
            'message' => "{$actor->full_name} set your overtime allowance to {$row->approved_hours}h"
                . ((float) $row->weekend_holiday_hours > 0 ? " and weekend / public holiday allowance to {$row->weekend_holiday_hours}h" : '')
                . " for {$month->format('F Y')}.",
            'reference_id' => $row->id,
            'reference_type' => OvertimeAuthorization::class,
            'category' => 'timesheet',
        ]);

        AuditService::log(
            action: 'OVERTIME_CAP_GRANTED',
            tableName: 'overtime_authorizations',
            recordId: $row->id,
            newValues: $row->toArray(),
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Employee hours cap saved.',
            'data' => $row,
        ], 201);
    }

    public function revoke($id)
    {
        $actor = Auth::user();
        $row = OvertimeAuthorization::findOrFail($id);

        if (!Access::canManageEmployee($actor, $row->user_id, 'timesheet')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $row->status = 'revoked';
        $row->save();

        Notification::create([
            'user_id' => $row->user_id,
            'type' => 'OVERTIME_REVOKED',
            'title' => 'Overtime Pre-Approval Revoked',
            'message' => "{$actor->full_name} revoked your overtime pre-approval for {$row->month_year->format('F Y')}.",
            'reference_id' => $row->id,
            'reference_type' => OvertimeAuthorization::class,
            'category' => 'timesheet',
        ]);

        AuditService::log(
            action: 'OVERTIME_PREAPPROVAL_REVOKED',
            tableName: 'overtime_authorizations',
            recordId: $row->id,
            logType: 'warning'
        );

        return response()->json(['status' => 'success', 'message' => 'Overtime pre-approval revoked.'], 200);
    }
}
