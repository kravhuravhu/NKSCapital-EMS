<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\TimesheetConfig;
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

        $configs = TimesheetConfig::with('updatedBy:id,first_name,last_name')
            ->orderBy('id')
            ->get();

        return response()->json(['status' => 'success', 'data' => $configs], 200);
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
            'configs.*.label' => 'nullable|string|max:255',
            'configs.*.daily_regular_hours' => 'required|numeric|min:1|max:24',
            'configs.*.max_hours_per_day' => 'required|numeric|min:1|max:24',
            'configs.*.max_regular_hours_monthly' => 'nullable|numeric|min:0|max:744',
            'configs.*.max_overtime_hours_monthly' => 'required|numeric|min:0|max:300',
            'configs.*.require_overtime_pre_approval' => 'required|boolean',
            'configs.*.allow_weekend_overtime' => 'required|boolean',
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

            $config->fill([
                'label' => $row['label'] ?? $config->label,
                'daily_regular_hours' => $row['daily_regular_hours'],
                'max_hours_per_day' => max((float) $row['daily_regular_hours'], (float) $row['max_hours_per_day']),
                'max_regular_hours_monthly' => $row['max_regular_hours_monthly'] !== '' ? $row['max_regular_hours_monthly'] : null,
                'max_overtime_hours_monthly' => $row['max_overtime_hours_monthly'],
                'require_overtime_pre_approval' => (bool) $row['require_overtime_pre_approval'],
                'allow_weekend_overtime' => (bool) $row['allow_weekend_overtime'],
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

            $updated[] = $config->fresh('updatedBy:id,first_name,last_name');
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet policy saved.',
            'data' => $updated,
        ], 200);
    }
}