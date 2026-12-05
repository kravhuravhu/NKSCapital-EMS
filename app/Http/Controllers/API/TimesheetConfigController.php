<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\TimesheetConfig;
use App\Models\User;
use App\Services\AuditService;
use App\Support\RoleCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class TimesheetConfigController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['super_admin', 'director', 'operational_manager', 'admin', 'manager'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $configs = TimesheetConfig::with([
            'updatedBy:id,first_name,last_name',
            'client:id,company_name',
        ])
            ->orderByRaw('CASE WHEN client_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('id')
            ->get();

        return response()->json(['status' => 'success', 'data' => $configs], 200);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['super_admin', 'director', 'operational_manager', 'admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
            'client_id' => 'nullable|exists:clients,id',
            'employee_type' => 'required|in:ps,pr,all',
            'service_type' => 'required|in:permanent,contractor,temporary,intern,all',
            'timesheet_arrangement' => 'required|in:permanent,client_contractor_160,general_contractor',
            'label' => 'required|string|max:255',
            'fixed_monthly_hours' => 'nullable|numeric|min:0|max:744',
            'daily_regular_hours' => 'required|numeric|min:1|max:24',
            'max_hours_per_day' => 'required|numeric|min:1|max:24',
            'max_overtime_hours_monthly' => 'required|numeric|min:0|max:300',
            'require_overtime_pre_approval' => 'required|boolean',
            'require_weekend_holiday_pre_approval' => 'required|boolean',
            'allow_wfh' => 'required|boolean',
            'allow_future_entries' => 'required|boolean',
            'submission_deadline_day' => 'required|integer|min:1|max:31',
            'close_after_days' => 'required|integer|min:0|max:365',
            'description' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        if (!Hash::check($request->password, $user->password)) {
            return response()->json(['status' => 'error', 'message' => 'Password is incorrect'], 422);
        }

        $clientPrefix = $request->filled('client_id') ? 'client-' . $request->client_id . ':' : '';
        $scopeKey = $clientPrefix . $request->employee_type . ':' . $request->service_type;

        if (TimesheetConfig::where('scope_key', $scopeKey)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'A policy already exists for that Client / Employee Type / Service Type combination. Edit the existing one instead.',
            ], 422);
        }

        $fixedHours = $request->timesheet_arrangement === 'general_contractor'
            ? null
            : ($request->filled('fixed_monthly_hours') ? (float) $request->fixed_monthly_hours : 160.00);

        $config = TimesheetConfig::create([
            'scope_key' => $scopeKey,
            'client_id' => $request->client_id ?: null,
            'employee_type' => $request->employee_type,
            'service_type' => $request->service_type,
            'timesheet_arrangement' => $request->timesheet_arrangement,
            'label' => trim($request->label),
            'fixed_monthly_hours' => $fixedHours,
            'daily_regular_hours' => $request->daily_regular_hours,
            'max_hours_per_day' => max((float) $request->daily_regular_hours, (float) $request->max_hours_per_day),
            'max_overtime_hours_monthly' => $request->max_overtime_hours_monthly,
            'require_overtime_pre_approval' => (bool) $request->require_overtime_pre_approval,
            'require_weekend_holiday_pre_approval' => (bool) $request->require_weekend_holiday_pre_approval,
            'allow_wfh' => (bool) $request->allow_wfh,
            'allow_future_entries' => (bool) $request->allow_future_entries,
            'submission_deadline_day' => (int) $request->submission_deadline_day,
            'close_after_days' => (int) $request->close_after_days,
            'description' => $request->description,
            'updated_by' => $user->id,
        ]);

        AuditService::log(
            action: 'TIMESHEET_CONFIG_CREATED',
            tableName: 'timesheet_configs',
            recordId: $config->id,
            newValues: $config->toArray(),
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet policy created.',
            'data' => $config->fresh(['updatedBy:id,first_name,last_name', 'client:id,company_name']),
        ], 201);
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['super_admin', 'director', 'operational_manager', 'admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
            'configs' => 'required|array|min:1',
            'configs.*.id' => 'required|exists:timesheet_configs,id',
            'configs.*.label' => 'required|string|max:255',
            'configs.*.timesheet_arrangement' => 'required|in:permanent,client_contractor_160,general_contractor',
            'configs.*.fixed_monthly_hours' => 'nullable|numeric|min:0|max:744',
            'configs.*.daily_regular_hours' => 'required|numeric|min:1|max:24',
            'configs.*.max_hours_per_day' => 'required|numeric|min:1|max:24',
            'configs.*.max_overtime_hours_monthly' => 'required|numeric|min:0|max:300',
            'configs.*.require_overtime_pre_approval' => 'required|boolean',
            'configs.*.require_weekend_holiday_pre_approval' => 'required|boolean',
            'configs.*.allow_wfh' => 'required|boolean',
            'configs.*.allow_future_entries' => 'required|boolean',
            'configs.*.submission_deadline_day' => 'required|integer|min:1|max:31',
            'configs.*.close_after_days' => 'required|integer|min:0|max:365',
            'configs.*.description' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        if (!Hash::check($request->password, $user->password)) {
            return response()->json(['status' => 'error', 'message' => 'Password is incorrect'], 422);
        }

        $updated = [];
        foreach ($request->configs as $row) {
            $config = TimesheetConfig::findOrFail($row['id']);
            $old = $config->toArray();

            $fixedHours = $row['timesheet_arrangement'] === 'general_contractor'
                ? null
                : ($row['fixed_monthly_hours'] !== '' && $row['fixed_monthly_hours'] !== null ? (float) $row['fixed_monthly_hours'] : 160.00);

            $config->fill([
                'label' => trim($row['label']),
                'timesheet_arrangement' => $row['timesheet_arrangement'],
                'fixed_monthly_hours' => $fixedHours,
                'daily_regular_hours' => $row['daily_regular_hours'],
                'max_hours_per_day' => max((float) $row['daily_regular_hours'], (float) $row['max_hours_per_day']),
                'max_overtime_hours_monthly' => $row['max_overtime_hours_monthly'],
                'require_overtime_pre_approval' => (bool) $row['require_overtime_pre_approval'],
                'require_weekend_holiday_pre_approval' => (bool) $row['require_weekend_holiday_pre_approval'],
                'allow_wfh' => (bool) $row['allow_wfh'],
                'allow_future_entries' => (bool) $row['allow_future_entries'],
                'submission_deadline_day' => (int) $row['submission_deadline_day'],
                'close_after_days' => (int) $row['close_after_days'],
                'description' => $row['description'] ?? $config->description,
                'updated_by' => $user->id,
            ]);
            $config->save();

            AuditService::log(
                action: 'TIMESHEET_CONFIG_UPDATED',
                tableName: 'timesheet_configs',
                recordId: $config->id,
                oldValues: $old,
                newValues: $config->fresh()->toArray(),
                logType: 'success'
            );

            $updated[] = $config->fresh(['updatedBy:id,first_name,last_name', 'client:id,company_name']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet policy saved.',
            'data' => $updated,
        ], 200);
    }

    public function assignEmployee(Request $request)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['super_admin', 'director', 'operational_manager', 'admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'timesheet_config_id' => 'nullable|exists:timesheet_configs,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $employee = User::findOrFail($request->user_id);
        $old = $employee->timesheet_config_id;
        $employee->timesheet_config_id = $request->timesheet_config_id ?: null;
        $employee->save();

        AuditService::log(
            action: 'EMPLOYEE_TIMESHEET_POLICY_ASSIGNED',
            tableName: 'users',
            recordId: $employee->id,
            oldValues: ['timesheet_config_id' => $old],
            newValues: ['timesheet_config_id' => $employee->timesheet_config_id],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Employee timesheet policy updated.',
            'data' => ['user_id' => $employee->id, 'timesheet_config_id' => $employee->timesheet_config_id],
        ], 200);
    }
}