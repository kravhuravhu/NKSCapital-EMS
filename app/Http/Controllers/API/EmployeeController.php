<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Services\AuditService;
use App\Services\EmployeeNumberService;
use App\Support\RoleCheck;
use App\Support\Access;
use App\Services\EmployeeLifecycleService;
use App\Services\LeaveAccrualService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use App\Services\TimesheetPolicyService;
use App\Models\EmployeeOnboardingItem;
use App\Models\Notification;

class EmployeeController extends Controller
{
    /**
     * POST /api/v1/employee/create
     * Admin creates employee profile. The employee sets their own password from an emailed link;
     * no password is generated for anyone to read or pass on.
     */
    public function createEmployee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'employee_type' => 'required|in:ps,pr',
            'service_type' => 'required|in:permanent,contractor,temporary,intern',
            'role' => 'required|in:employee,manager,director,operational_manager,recruiter,admin,super_admin',
            'employee_number' => 'nullable|string|unique:users,employee_number',
            'id_number' => 'nullable|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'position' => 'nullable|string',
            'manager_id' => 'nullable|exists:users,id',
            'client_id' => 'nullable|exists:clients,id',
            'project_id' => 'nullable|exists:projects,id',
            // The hire date drives leave accrual and service-length rules, so it is not optional
            'hire_date' => 'required|date',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string',
            'emergency_contact_phone' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $actor = Auth::user();
        $lifecycle = app(EmployeeLifecycleService::class);

        if (! Access::canGrantRole($actor, $request->role)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only a super admin can create administrators.'
            ], 403);
        }

        if ($problem = $lifecycle->managerProblem($request->manager_id ? (int) $request->manager_id : null)) {
            return response()->json(['status' => 'error', 'message' => $problem, 'errors' => ['manager_id' => [$problem]]], 422);
        }

        if ($request->employee_type === 'ps' && !$request->client_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'PS employee must have a client assigned'
            ], 422);
        }

        if ($request->employee_type === 'pr' && !$request->project_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'PR employee must have a project assigned'
            ], 422);
        }

        $employeeNumber = $request->employee_number ?? app(EmployeeNumberService::class)->generate();

        $user = User::create([
            'employee_number' => $employeeNumber,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            // Unusable until the employee sets their own through the emailed link
            'password' => Hash::make(Str::random(40)),
            'id_number' => $request->id_number,
            'phone' => $request->phone,
            'department' => $request->department,
            'position' => $request->position,
            'role' => $request->role,
            'employee_type' => $request->employee_type,
            'service_type' => $request->service_type,
            'manager_id' => $request->manager_id,
            'client_id' => $request->client_id,
            'project_id' => $request->project_id,
            'hire_date' => $request->hire_date,
            'address' => $request->address,
            'emergency_contact_name' => $request->emergency_contact_name,
            'emergency_contact_phone' => $request->emergency_contact_phone,
            'is_active' => true,
        ]);

        $user->assignRole($request->role);

        if ($user->employee_type === 'pr' && $user->project_id) {
            $assignmentCreated = $this->ensurePrimaryProjectAssignment($user, (int) $user->project_id, Auth::user());
            if ($assignmentCreated) {
                AuditService::log(
                    action: 'EMPLOYEE_PROJECT_ASSIGNED', tableName: 'project_assignments', recordId: $user->id,
                    newValues: ['project_id' => (int) $user->project_id], userId: Auth::id(),
                );
            }
        }

        // Fixed entitlements are given up front; accruing types start at zero and build up
        $opening = app(LeaveAccrualService::class)->initialBalances($user);

        $welcomeSent = $lifecycle->sendWelcome($user);

        AuditService::log(
            action: 'EMPLOYEE_CREATED',
            tableName: 'users',
            recordId: $user->id,
            newValues: ['email' => $user->email, 'role' => $user->role, 'hire_date' => $request->hire_date, 'opening_balances' => $opening, 'welcome_email_sent' => $welcomeSent],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => $welcomeSent
                ? 'Employee created. A welcome email with a link to set their password was sent.'
                : 'Employee created, but the welcome email could not be sent. Use "Send welcome email" to try again.',
            'data' => [
                'user' => $user,
                'welcome_email_sent' => $welcomeSent,
                'opening_balances' => $opening,
                'roles' => $user->getRoleNames(),
            ]
        ], 201);
    }

    /**
     * POST /api/v1/employee/resend-welcome/{id}
     */
    public function resendWelcome($id)
    {
        $user = User::findOrFail($id);

        if (! $user->is_active) {
            return response()->json(['status' => 'error', 'message' => 'This employee is deactivated.'], 422);
        }

        $sent = app(EmployeeLifecycleService::class)->sendWelcome($user);

        AuditService::log(action: 'EMPLOYEE_WELCOME_RESENT', tableName: 'users', recordId: $user->id, newValues: ['sent' => $sent]);

        return $sent
            ? response()->json(['status' => 'success', 'message' => 'Welcome email sent to ' . $user->email . '.'], 200)
            : response()->json(['status' => 'error', 'message' => 'The email could not be sent. Check the mail settings and try again.'], 502);
    }

    /**
     * GET /api/v1/employee/profile/{id}
     * Get employee profile
     */
    public function getProfile($id)
    {
        $user = User::with(['manager', 'client', 'project', 'employeeType', 'serviceType', 'timesheetConfig'])
                    ->findOrFail($id);

        $authUser = Auth::user();
        if ($authUser->id !== $user->id && ! Access::canManageEmployee($authUser, $user, 'leave')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to view this profile'
            ], 403);
        }

        $canSeeSensitive = $authUser->id === $user->id || Access::isOrgWide($authUser);
        $policy = app(TimesheetPolicyService::class)->forUser($user);
        $onboarding = EmployeeOnboardingItem::where('user_id', $user->id)
            ->orderBy('id')
            ->get(['item_key', 'label', 'status', 'completed_at']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'employee_number' => $user->employee_number,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'company_email' => $user->company_email,
                'pending_company_email' => (bool) $user->pending_company_email,
                'id_number' => $canSeeSensitive ? $user->id_number : null,
                'phone' => $user->phone,
                'address' => $user->address,
                'emergency_contact_name' => $user->emergency_contact_name,
                'emergency_contact_phone' => $user->emergency_contact_phone,
                'department' => $user->department,
                'position' => $user->position,
                'role' => $user->role,
                'employee_type' => $user->employee_type,
                'employee_type_details' => $user->employeeType,
                'service_type' => $user->service_type,
                'service_type_details' => $user->serviceType,
                'timesheet_policy' => $policy,
                'manager' => $user->manager ? $user->manager->full_name : null,
                'manager_email' => $user->manager?->email,
                'manager_id' => $user->manager_id,
                'client' => $user->client ? $user->client->company_name : null,
                'client_id' => $user->client_id,
                'project' => $user->project ? $user->project->name : null,
                'project_code' => $user->project?->project_code,
                'project_id' => $user->project_id,
                'hire_date' => $user->hire_date,
                'termination_date' => $user->termination_date,
                'months_of_service' => $user->getMonthsOfService(),
                'leave_balance_annual' => $user->leave_balance_annual,
                'leave_balance_sick' => $user->leave_balance_sick,
                'leave_balance_family' => $user->leave_balance_family,
                'leave_balance_study' => $user->leave_balance_study,
                'leave_balance_maternity' => $user->leave_balance_maternity,
                'leave_balance_paternity' => $user->leave_balance_paternity,
                'two_factor_enabled' => (bool) $user->two_factor_enabled,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'is_active' => $user->is_active,
                'profile_photo' => $user->profile_photo,
                'profile_photo_url' => $user->profile_photo_url,
                'has_custom_photo' => $user->hasCustomPhoto(),
                'onboarding_items' => $onboarding,
            ]
        ], 200);
    }

    /**
     * PUT /api/v1/employee/update
     * Employee updates own profile (limited fields)
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string',
            'emergency_contact_phone' => 'nullable|string',
            'profile_photo' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user->update($request->only([
            'phone', 'address', 'emergency_contact_name', 
            'emergency_contact_phone', 'profile_photo'
        ]));

        return response()->json([
            'status' => 'success',
            'message' => 'Profile updated successfully',
            'data' => $user
        ], 200);
    }

    /**
     * 
     */
    public function updateRoles(Request $request, $id)
    {
        $authUser = Auth::user();

        if (! RoleCheck::has($authUser, ['admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'roles' => 'required|array|min:1',
            'roles.*' => 'string|exists:roles,name',
            'primary_role' => 'required|string|exists:roles,name',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        if (! in_array($request->primary_role, $request->roles, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Primary role must be one of the selected roles.',
            ], 422);
        }

        $target = User::findOrFail($id);

        if ($target->id === $authUser->id) {
            return response()->json(['status' => 'error', 'message' => 'You cannot change your own roles.'], 403);
        }

        // Only a super admin can hand out or take away the admin roles
        foreach (Access::PRIVILEGED_ROLES as $privileged) {
            $adding = in_array($privileged, $request->roles, true) && ! $target->hasRole($privileged);
            $removing = $target->hasRole($privileged) && ! in_array($privileged, $request->roles, true);

            if (($adding || $removing) && ! Access::canGrantRole($authUser, $privileged)) {
                return response()->json(['status' => 'error', 'message' => "Only a super admin can change the {$privileged} role."], 403);
            }
        }

        if ($target->hasRole('super_admin') && ! in_array('super_admin', $request->roles, true)
            && User::role('super_admin')->where('is_active', true)->where('id', '!=', $target->id)->count() === 0) {
            return response()->json(['status' => 'error', 'message' => 'This is the only super admin. Appoint another first.'], 422);
        }

        $oldRoles = $target->getRoleNames()->toArray();
        $oldPrimary = $target->role;

        $target->syncRoles($request->roles);

        $primary = $request->primary_role;

        // users.role is an enum that includes super_admin; keep it exactly as chosen
        $target->role = in_array($primary, ['employee', 'manager', 'director', 'operational_manager', 'admin', 'recruiter', 'super_admin'], true)
            ? $primary
            : 'employee';

        $target->save();

        AuditService::log(
            action: 'EMPLOYEE_ROLES_UPDATED',
            tableName: 'users',
            recordId: $target->id,
            oldValues: ['roles' => $oldRoles, 'primary_role' => $oldPrimary],
            newValues: ['roles' => $request->roles, 'primary_role' => $target->role],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Roles updated',
            'data' => [
                'user_id' => $target->id,
                'roles' => $target->getRoleNames(),
                'primary_role' => $target->role,
            ],
        ], 200);
    }

    /**
     * GET /api/v1/employee/show/{id}
     *
     * Full editable snapshot used by the Admin edit modal.
     * Unlike /employee/profile/{id}, this returns everything the edit form
     * binds, including admin-only fields like is_active and manager/client/project.
     */
    public function showProfile($id)
    {
        $authUser = Auth::user();

        if (!RoleCheck::has($authUser, ['admin', 'super_admin', 'director'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to view this profile.'
            ], 403);
        }

        $user = User::with(['manager:id,first_name,last_name', 'client:id,company_name', 'project:id,name'])
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $user->id,
                'employee_number' => $user->employee_number,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'id_number' => $user->id_number,
                'department' => $user->department,
                'position' => $user->position,
                'role' => $user->role,
                'employee_type' => $user->employee_type,
                'service_type' => $user->service_type,
                'manager_id' => $user->manager_id,
                'manager_name' => $user->manager?->full_name,
                'client_id' => $user->client_id,
                'client_name' => $user->client?->company_name,
                'project_id' => $user->project_id,
                'project_name' => $user->project?->name,
                'hire_date' => $user->hire_date?->format('Y-m-d'),
                'termination_date' => $user->termination_date?->format('Y-m-d'),
                'is_active' => (bool) $user->is_active,
                'address' => $user->address,
                'emergency_contact_name' => $user->emergency_contact_name,
                'emergency_contact_phone' => $user->emergency_contact_phone,
                'profile_photo_url' => $user->profile_photo_url,
            ]
        ], 200);
    }

    /**
     * PUT /api/v1/employee/update-full/{id}
     * HR-style edit of an employee record. Only fields on the whitelist can change: roles go through
     * Manage roles, activation through Deactivate and Reactivate, balances through the leave ledger.
     */
    public function updateFullProfile(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $authUser = Auth::user();

        // Managers are not HR: they used to be able to rewrite any record, including roles and passwords
        if (! Access::isOrgWide($authUser)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to update this profile'
            ], 403);
        }

        $mayAssignProject = Access::canAdministerProjects($authUser);
        if (!$mayAssignProject && $request->has('project_id')
            && (string) $request->input('project_id') !== (string) $user->project_id) {
            return response()->json(['status' => 'error', 'message' => 'Only administrators can change project assignments.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $id,
            'id_number' => 'nullable|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'position' => 'nullable|string',
            'role' => 'nullable|in:employee,manager,director,operational_manager,recruiter,admin,super_admin',
            'employee_type' => 'nullable|in:ps,pr',
            'service_type' => 'nullable|in:permanent,contractor,temporary,intern',
            'manager_id' => 'nullable|exists:users,id',
            'client_id' => 'nullable|exists:clients,id',
            'project_id' => 'nullable|exists:projects,id',
            'hire_date' => 'nullable|date',
            'address' => 'nullable|string',
            'emergency_contact_name' => 'nullable|string',
            'emergency_contact_phone' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($request->has('is_active') && (bool) $request->is_active !== (bool) $user->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => 'Use Deactivate or Reactivate to change whether an account is active.'
            ], 422);
        }

        $fields = ['first_name', 'last_name', 'email', 'id_number', 'phone', 'department', 'position', 'employee_type', 'service_type',
            'manager_id', 'client_id', 'project_id', 'hire_date', 'address', 'emergency_contact_name', 'emergency_contact_phone'];

        $oldValues = $user->only(array_merge($fields, ['role']));

        $nextType = $request->input('employee_type', $user->employee_type);
        $nextClient = $request->input('client_id', $user->client_id);
        $nextProject = $request->input('project_id', $user->project_id);

        if ($nextType === 'ps' && !$nextClient) {
            return response()->json(['status' => 'error', 'message' => 'PS employee must have a client assigned.'], 422);
        }

        if ($nextType === 'pr' && !$nextProject) {
            return response()->json(['status' => 'error', 'message' => 'PR employee must have a project assigned.'], 422);
        }

        if ($request->filled('manager_id') && (int) $request->manager_id !== (int) $user->manager_id) {
            if ($problem = app(EmployeeLifecycleService::class)->managerProblem((int) $request->manager_id, $user)) {
                return response()->json(['status' => 'error', 'message' => $problem, 'errors' => ['manager_id' => [$problem]]], 422);
            }
        }

        // A role change is a grant: same rules as Manage roles
        $newRole = $request->input('role');

        if ($newRole && $newRole !== $user->role) {
            if ($user->id === $authUser->id) {
                return response()->json(['status' => 'error', 'message' => 'You cannot change your own role.'], 403);
            }

            if (! Access::canGrantRole($authUser, $newRole) || (RoleCheck::has($user, Access::PRIVILEGED_ROLES) && ! RoleCheck::has($authUser, ['super_admin']))) {
                return response()->json(['status' => 'error', 'message' => 'Only a super admin can change administrator roles.'], 403);
            }
        }

        $user->update($request->only($fields));

        if ($mayAssignProject && $nextType === 'pr' && $nextProject) {
            $assignmentCreated = $this->ensurePrimaryProjectAssignment($user, (int) $nextProject, $authUser);
            if ($assignmentCreated) {
                AuditService::log(
                    action: 'EMPLOYEE_PROJECT_ASSIGNED', tableName: 'project_assignments', recordId: $user->id,
                    oldValues: ['project_id' => $oldValues['project_id'] ?? null],
                    newValues: ['project_id' => (int) $nextProject], userId: $authUser->id,
                );
            }
        }

        if ($newRole && $newRole !== $user->role) {
            // Swap only the old primary role; any extra roles the person holds stay
            if ($user->role && $user->hasRole($user->role)) {
                $user->removeRole($user->role);
            }

            $user->assignRole($newRole);
            $user->role = $newRole;
            $user->save();
        }

        AuditService::log(
            action: 'EMPLOYEE_PROFILE_UPDATED',
            tableName: 'users',
            recordId: $user->id,
            oldValues: $oldValues,
            newValues: $user->only(array_keys($oldValues)),
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Employee profile updated successfully',
            'data' => $user->fresh()
        ], 200);
    }

    /**
     * GET /api/v1/employee/offboarding-preview/{id}?last_day=YYYY-MM-DD
     * What deactivating this person would move, cancel or leave behind.
     */
    public function offboardingPreview(Request $request, $id)
    {
        $employee = User::findOrFail($id);
        $lastDay = Carbon::parse($request->query('last_day', now()->toDateString()))->startOfDay();

        return response()->json([
            'status' => 'success',
            'data' => app(EmployeeLifecycleService::class)->preview($employee, $lastDay),
        ], 200);
    }

    /**
     * POST /api/v1/employee/deactivate/{id}
     * Body (all optional): last_day, replacement_manager_id, assets_acknowledged, reason.
     * A future last_day schedules the switch-off; the account stays usable until then.
     */
    public function deactivateEmployee(Request $request, $id)
    {
        if (! RoleCheck::has(Auth::user(), ['admin', 'super_admin'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to deactivate employees'], 403);
        }

        $validator = Validator::make($request->all(), [
            'last_day' => 'nullable|date',
            'replacement_manager_id' => 'nullable|exists:users,id',
            'assets_acknowledged' => 'nullable|boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $result = app(EmployeeLifecycleService::class)->offboard(
            User::findOrFail($id),
            Carbon::parse($request->input('last_day', now()->toDateString()))->startOfDay(),
            Auth::user(),
            $request->filled('replacement_manager_id') ? (int) $request->replacement_manager_id : null,
            $request->boolean('assets_acknowledged'),
            $request->input('reason')
        );

        if (! $result['ok']) {
            return response()->json(array_filter([
                'status' => 'error',
                'message' => $result['message'],
                'needs' => $result['needs'] ?? null,
            ]), $result['status']);
        }

        return response()->json(['status' => 'success', 'message' => $result['message'], 'data' => $result['data']], 200);
    }

    /**
     * POST /api/v1/employee/reactivate/{id}
     * Reverse of deactivate: re-enables login and clears the last day. Leave accrual does not back-pay the time away.
     */
    public function reactivateEmployee($id)
    {
        $authUser = Auth::user();

        if (!RoleCheck::has($authUser, ['admin', 'super_admin', 'director'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized to reactivate employees.'], 403);
        }

        $user = User::findOrFail($id);

        if ($user->is_active && ! $user->termination_date) {
            return response()->json(['status' => 'error', 'message' => 'Employee is already active.'], 422);
        }

        $result = app(EmployeeLifecycleService::class)->reactivate($user, $authUser);

        return response()->json([
            'status' => 'success',
            'message' => $user->is_active && $result['gap_periods'] === 0 ? 'Employee reactivated successfully.' : 'Employee reactivated. Accrual skips the time they were away.',
            'data' => ['id' => $user->id, 'name' => $user->full_name, 'is_active' => true, 'termination_date' => null],
        ], 200);
    }

    /**
     * POST /api/v1/employee/upload-photo
     * Upload profile photo
     */
    public function uploadPhoto(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();
        $photo = $request->file('photo');

        if ($user->profile_photo) {
            $old = 'profile-photos/' . $user->profile_photo;

            if (Storage::disk('public')->exists($old)) {
                Storage::disk('public')->delete($old);
            }
        }

        $filename = (string) Str::uuid() . '.' . strtolower($photo->getClientOriginalExtension());
        $photo->storeAs('profile-photos', $filename, 'public');

        $user->profile_photo = $filename;
        $user->save();

        $user = $user->fresh();

        AuditService::log(
            action: 'EMPLOYEE_PHOTO_UPLOADED',
            tableName: 'users',
            recordId: $user->id,
            newValues: ['profile_photo' => $filename],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Photo uploaded',
            'data' => [
                'profile_photo' => $user->profile_photo,
                'profile_photo_url' => $user->profile_photo_url,
            ],
        ], 200);
    }

    /**
     * GET /api/v1/employee/list
     * List employees with filters
     */
    public function listEmployees(Request $request)
    {
        $actor = Auth::user();
        $orgWide = Access::isOrgWide($actor);
        $query = User::query();

        if (! $orgWide && RoleCheck::has($actor, ['manager'])) {
            $managerIds = Access::approverIds($actor, 'timesheet');
            $query->where('id', '!=', $actor->id)
                ->where(function ($team) use ($managerIds) {
                    $team->whereIn('manager_id', $managerIds)
                        ->orWhereHas('project', fn ($project) => $project->whereIn('projects.project_manager_id', $managerIds))
                        ->orWhereHas('projectAssignments', fn ($assignment) => $assignment
                            ->where('is_active', true)
                            ->whereHas('project', fn ($project) => $project->whereIn('projects.project_manager_id', $managerIds)));
                });
        } elseif (! $orgWide && RoleCheck::has($actor, ['recruiter'])) {
            $query->whereIn('role', ['manager', 'director', 'operational_manager', 'admin', 'recruiter']);
        } elseif (! $orgWide) {
            $query->whereKey($actor->id);
        }

        if (! $orgWide) {
            $query->select([
                'id', 'first_name', 'last_name', 'email', 'employee_number', 'role', 'employee_type',
                'service_type', 'department', 'position', 'manager_id', 'client_id', 'project_id',
                'is_active', 'hire_date',
            ]);
        }

        // Filters (as per M2 API spec)
        if ($request->has('role')) {
            $query->where('role', $request->role);
        }
        if ($request->has('employee_type')) {
            $query->where('employee_type', $request->employee_type);
        }
        if ($request->has('service_type')) {
            $query->where('service_type', $request->service_type);
        }
        if ($request->has('department')) {
            $query->where('department', $request->department);
        }
        if ($request->has('is_active')) {
            $query->where('is_active', $request->is_active);
        }
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('first_name', 'LIKE', "%{$search}%")
                  ->orWhere('last_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('employee_number', 'LIKE', "%{$search}%");
            });
        }

        $users = $query->paginate($request->per_page ?? 15);

        return response()->json([
            'status' => 'success',
            'data' => $users
        ], 200);
    }

    /**
     * GET /api/v1/employee/history/{id}
     * Get employment history
     */
    public function getHistory($id)
    {
        $user = User::with(['contracts', 'leaveRequests', 'projectAssignments'])->findOrFail($id);

        // Check permission
        $authUser = Auth::user();
        if ($authUser->id !== $user->id && ! Access::canManageEmployee($authUser, $user, 'leave')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to view this history'
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'employee' => [
                    'id' => $user->id,
                    'name' => $user->full_name,
                    'employee_number' => $user->employee_number,
                ],
                'contracts' => $user->contracts,
                'leave_history' => $user->leaveRequests()->where('status', 'approved')->get(),
                'project_history' => $user->projectAssignments,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/employee/client/assign
     * Assign client to PS employee
     */
    public function assignClient(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'client_id' => 'required|exists:clients,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Check permission
        if (! Access::isOrgWide(Auth::user())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to assign clients'
            ], 403);
        }

        $user = User::findOrFail($request->user_id);
        $user->client_id = $request->client_id;
        $user->employee_type = 'ps';
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Client assigned successfully',
            'data' => [
                'user_id' => $user->id,
                'name' => $user->full_name,
                'client_id' => $user->client_id,
                'client' => $user->client,
                'employee_type' => $user->employee_type,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/employee/project/assign
     * Assign project to PR employee
     */
    public function assignProject(Request $request)
    {
        // Check permission
        if (! Access::canAdministerProjects(Auth::user())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to assign projects'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'project_id' => 'required|exists:projects,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($request->user_id);
        $actor = Auth::user();
        $previousProject = $user->project_id;
        $user->project_id = $request->project_id;
        $user->employee_type = 'pr';
        $user->save();
        $assignmentCreated = $this->ensurePrimaryProjectAssignment($user, (int) $request->project_id, $actor);

        if ($assignmentCreated) {
            AuditService::log(
                action: 'EMPLOYEE_PROJECT_ASSIGNED', tableName: 'project_assignments', recordId: $user->id,
                oldValues: ['project_id' => $previousProject], newValues: ['project_id' => (int) $request->project_id],
                userId: $actor->id,
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Project assigned successfully',
            'data' => [
                'user_id' => $user->id,
                'name' => $user->full_name,
                'project_id' => $user->project_id,
                'project' => $user->project,
                'employee_type' => $user->employee_type,
            ]
        ], 200);
    }

    private function ensurePrimaryProjectAssignment(User $employee, int $projectId, User $actor): bool
    {
        if (ProjectAssignment::where('project_id', $projectId)->where('user_id', $employee->id)->where('is_active', true)->exists()) {
            return false;
        }

        ProjectAssignment::create([
            'project_id' => $projectId, 'user_id' => $employee->id, 'role' => 'team_member',
            'allocation_percentage' => 100, 'assigned_date' => now()->toDateString(), 'is_active' => true,
        ]);
        Notification::create([
            'user_id' => $employee->id, 'type' => 'PROJECT_ASSIGNED', 'title' => 'Project Assignment Added',
            'message' => "{$actor->full_name} assigned you to " . Project::whereKey($projectId)->value('name') . '.',
            'reference_id' => $projectId, 'reference_type' => Project::class, 'category' => 'project',
        ]);

        return true;
    }

    /**
     * POST /api/v1/employee/role/assign
     * Assign role to user (Admin only)
     */
    public function assignRoleToUser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'role' => 'required|string|exists:roles,name',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Check permission
        if (!RoleCheck::has(Auth::user(), ['admin', 'super_admin'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to assign roles'
            ], 403);
        }

        $user = User::findOrFail($request->user_id);

        if ($user->id === Auth::id()) {
            return response()->json(['status' => 'error', 'message' => 'You cannot change your own role.'], 403);
        }

        if (! Access::canGrantRole(Auth::user(), $request->role)
            || (RoleCheck::has($user, Access::PRIVILEGED_ROLES) && ! RoleCheck::has(Auth::user(), ['super_admin']))) {
            return response()->json(['status' => 'error', 'message' => 'Only a super admin can change administrator roles.'], 403);
        }

        $user->syncRoles([$request->role]);
        $user->role = in_array($request->role, ['employee', 'manager', 'director', 'operational_manager', 'admin', 'recruiter', 'super_admin'], true) ? $request->role : $user->role;
        $user->save();

        AuditService::log(action: 'EMPLOYEE_ROLE_ASSIGNED', tableName: 'users', recordId: $user->id, newValues: ['role' => $request->role]);

        return response()->json([
            'status' => 'success',
            'message' => 'Role assigned successfully',
            'data' => [
                'user_id' => $user->id,
                'name' => $user->full_name,
                'role' => $user->role,
                'roles' => $user->getRoleNames(),
            ]
        ], 200);
    }

    public function requestProfileUpdate(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'field' => 'required|string|max:100',
            'requested_value' => 'required|string|max:500',
            'reason' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        AuditService::log(
            action: 'PROFILE_UPDATE_REQUESTED',
            tableName: 'users',
            recordId: $user->id,
            newValues: [
                'field' => $request->field,
                'requested_value' => $request->requested_value,
                'reason' => $request->reason,
            ],
            logType: 'info'
        );

        $hrAdmins = User::whereIn('role', ['admin', 'super_admin'])
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->get();

        foreach ($hrAdmins as $hr) {
            Notification::create([
                'user_id' => $hr->id,
                'type' => 'PROFILE_UPDATE_REQUESTED',
                'title' => 'Profile Update Requested',
                'message' => "{$user->full_name} ({$user->employee_number}) requested an update to {$request->field}: \"{$request->requested_value}\"."
                    . ($request->reason ? " Note: {$request->reason}" : ''),
                'action_url' => route('portal.admin.employees', [], false),
                'action_label' => 'Open employees',
                'reference_id' => $user->id,
                'reference_type' => User::class,
                'category' => 'general',
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Your update request has been sent to HR / Administration.',
        ], 200);
    }

    private function generateEmployeeNumber(): string
    {
        $prefix = 'EN';
        $year = date('y');

        do {
            // 4 random letters/numbers
            $random = strtoupper(Str::random(4));

            $employeeNumber = $prefix . $year . $random;
        } while (
            User::where('employee_number', $employeeNumber)->exists()
        );

        return $employeeNumber;
    }
}
