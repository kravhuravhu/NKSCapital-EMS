<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use App\Support\Access;
use App\Support\RoleCheck;

class RoleController extends Controller
{
    /** The seven built-in roles. The application's route and controller checks are written against these names. */
    private const SYSTEM_ROLES = ['super_admin', 'admin', 'director', 'operational_manager', 'manager', 'recruiter', 'employee'];

    /** Values users.role (enum) can hold. */
    private const COLUMN_ROLES = ['employee', 'manager', 'director', 'operational_manager', 'recruiter', 'admin', 'super_admin'];

    /**
     * Same rule EmployeeController applies: only a super admin may grant or take away
     * super_admin / admin, and nobody changes their own roles.
     */
    private function denyRoleChange(User $target, string $role): ?\Illuminate\Http\JsonResponse
    {
        $actor = Auth::user();

        if ($target->id === $actor->id) {
            return response()->json(['status' => 'error', 'message' => 'You cannot change your own roles.'], 403);
        }

        if (! Access::canGrantRole($actor, $role)
            || (RoleCheck::has($target, Access::PRIVILEGED_ROLES) && ! RoleCheck::has($actor, ['super_admin']))) {
            AuditService::logWarning('ROLE_CHANGE_FORBIDDEN', 'users', $target->id, [
                'actor_id' => $actor->id,
                'role' => $role,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Only a super admin can change the admin or super admin roles.',
            ], 403);
        }

        return null;
    }

    /**
     * POST /api/v1/admin/roles/create
     */
    public function createRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:roles,name',
            'guard_name' => 'nullable|string|in:web,api',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $role = Role::create([
            'name' => $request->name,
            'guard_name' => $request->guard_name ?? 'web',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Role created successfully',
            'data' => $role
        ], 201);
    }

    /**
     * GET /api/v1/admin/roles/list
     */
    public function listRoles(Request $request)
    {
        $roles = Role::with('permissions')->get();

        return response()->json([
            'status' => 'success',
            'data' => $roles
        ], 200);
    }

    /**
     * PUT /api/v1/admin/roles/update/{id}
     */
    public function updateRole(Request $request, $id)
    {
        $role = Role::findOrFail($id);

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'System roles cannot be renamed.',
            ], 400);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:roles,name,' . $id,
            'guard_name' => 'nullable|string|in:web,api',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $role->update([
            'name' => $request->name,
            'guard_name' => $request->guard_name ?? 'web',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Role updated successfully',
            'data' => $role
        ], 200);
    }

    /**
     * DELETE /api/v1/admin/roles/delete/{id}
     */
    public function deleteRole($id)
    {
        $role = Role::findOrFail($id);

        // Prevent deleting critical roles
        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete system role'
            ], 400);
        }

        $role->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Role deleted successfully'
        ], 200);
    }

    /**
     * POST /api/v1/admin/roles/assign/{userId}
     */
    public function assignRole(Request $request, $userId)
    {
        $user = User::findOrFail($userId);

        $validator = Validator::make($request->all(), [
            'role' => 'required|string|exists:roles,name',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($denied = $this->denyRoleChange($user, $request->role)) {
            return $denied;
        }

        $user->assignRole($request->role);

        if (in_array($request->role, self::COLUMN_ROLES, true)) {
            $user->role = $request->role;
            $user->save();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Role assigned successfully',
            'data' => [
                'user' => $user->only(['id', 'first_name', 'last_name', 'email', 'role']),
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ], 200);
    }

    /**
     * DELETE /api/v1/admin/roles/remove/{userId}
     */
    public function removeRole(Request $request, $userId)
    {
        $user = User::findOrFail($userId);

        $validator = Validator::make($request->all(), [
            'role' => 'required|string|exists:roles,name',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($denied = $this->denyRoleChange($user, $request->role)) {
            return $denied;
        }

        if ($request->role === 'super_admin' && $user->hasRole('super_admin')
            && User::role('super_admin')->where('is_active', true)->where('id', '!=', $user->id)->count() === 0) {
            return response()->json(['status' => 'error', 'message' => 'This is the only super admin. Appoint another first.'], 422);
        }

        $user->removeRole($request->role);

        $remaining = $user->getRoleNames()->toArray();

        if ($user->role === $request->role) {
            $candidate = in_array('employee', $remaining, true) ? 'employee' : ($remaining[0] ?? 'employee');
            if (!in_array($candidate, self::COLUMN_ROLES, true)) {
                $candidate = 'employee';
            }
            $user->role = $candidate;
            $user->save();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Role removed successfully',
            'data' => [
                'user' => $user->only(['id', 'first_name', 'last_name', 'email', 'role']),
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ], 200);
    }

    /**
     * GET /api/v1/admin/roles/permissions/{roleId}
     */
    public function getRolePermissions($roleId)
    {
        $role = Role::with('permissions')->findOrFail($roleId);

        return response()->json([
            'status' => 'success',
            'data' => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ]
        ], 200);
    }

    /**
     * POST /api/v1/admin/roles/permissions/assign
     */
    public function assignPermission(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role' => 'required|string|exists:roles,name',
            'permissions' => 'required|array',
            'permissions.*' => 'required|string|exists:permissions,name',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        if (!Hash::check((string) $request->input('password'), Auth::user()->password)) {
            AuditService::logWarning('ROLE_PERMISSIONS_PASSWORD_FAILED', 'roles', 0, [
                'actor_id' => Auth::id(),
            ]);
            return response()->json(['status' => 'error', 'message' => 'Password is incorrect'], 422);
        }

        if (in_array($request->role, Access::PRIVILEGED_ROLES, true) && ! RoleCheck::has(Auth::user(), ['super_admin'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only a super admin can change the permissions of the admin roles.',
            ], 403);
        }

        $role = Role::findByName($request->role);
        $role->syncPermissions($request->permissions);

        return response()->json([
            'status' => 'success',
            'message' => 'Permissions assigned successfully',
            'data' => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ]
        ], 200);
    }

    /**
     * POST /api/v1/admin/roles/permissions/remove
     */
    public function removePermission(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role' => 'required|string|exists:roles,name',
            'permission' => 'required|string|exists:permissions,name',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $role = Role::findByName($request->role);
        $role->revokePermissionTo($request->permission);

        return response()->json([
            'status' => 'success',
            'message' => 'Permission removed successfully',
            'data' => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ]
        ], 200);
    }
}