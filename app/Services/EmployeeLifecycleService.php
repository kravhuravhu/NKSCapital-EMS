<?php

namespace App\Services;

use App\Models\ApprovalDelegation;
use App\Models\AssetCustodyHistory;
use App\Models\Contract;
use App\Models\LeaveBalance;
use App\Models\LeaveCalendar;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\PRTimesheet;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\User;
use App\Support\Access;
use App\Support\RoleCheck;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;

/**
 * Joining and leaving. Everything that has to move when someone starts or goes lives here,
 * so the screens and the API behave the same way.
 */
class EmployeeLifecycleService
{
    public const MANAGER_ROLES = ['manager', 'director', 'operational_manager', 'admin', 'super_admin'];

    // ------------------------------------------------------------------
    // Joining
    // ------------------------------------------------------------------

    /** A reason this person cannot be someone's manager, or null when fine. */
    public function managerProblem(?int $managerId, ?User $employee = null): ?string
    {
        if (! $managerId) {
            return null;
        }

        $manager = User::find($managerId);

        if (! $manager || ! $manager->is_active) {
            return 'The selected manager is not an active employee.';
        }

        if ($employee && $manager->id === $employee->id) {
            return 'An employee cannot be their own manager.';
        }

        if (! RoleCheck::has($manager, self::MANAGER_ROLES)) {
            return 'The selected manager does not have a manager role.';
        }

        // Walking up from the manager must never come back to the employee
        if ($employee) {
            $cursor = $manager;

            for ($i = 0; $i < 15 && $cursor?->manager_id; $i++) {
                if ((int) $cursor->manager_id === $employee->id) {
                    return 'That would create a reporting loop: the selected manager already reports to this employee.';
                }

                $cursor = User::find($cursor->manager_id);
            }
        }

        return null;
    }

    /** Email a link to set a password. Returns false when the mail could not be sent. */
    public function sendWelcome(User $user): bool
    {
        try {
            $token = Password::broker()->createToken($user);
            $params = ['token' => $token, 'email' => $user->email];
            $link = Route::has('password.reset') ? route('password.reset', $params) : url('/reset-password/' . $token) . '?email=' . urlencode($user->email);
            $minutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);

            Mail::to($user->email)->send(new \App\Mail\BrandedMail(
                mailSubject: 'Welcome to NKS Capital: set your password',
                heading: 'Welcome to NKS Capital',
                paragraphs: [
                    'Your Employee Management System account has been created. Set a password to sign in.',
                    "The link works for {$minutes} minutes. If it expires, ask your administrator to send a new one.",
                ],
                details: ['Employee number' => (string) $user->employee_number, 'Sign-in email' => (string) $user->email],
                actionUrl: $link,
                actionLabel: 'Set your password',
                greeting: 'Hi ' . ($user->first_name ?: 'there') . ',',
                tone: 'success',
                preheader: 'Your NKS Capital account is ready',
            ));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    // ------------------------------------------------------------------
    // Leaving
    // ------------------------------------------------------------------

    /** What leaving would touch. Read-only, safe to call any time. */
    public function preview(User $employee, Carbon $lastDay): array
    {
        $reports = User::where('manager_id', $employee->id)->where('is_active', true)->orderBy('first_name')->get(['id', 'first_name', 'last_name']);

        $projects = Project::where('project_manager_id', $employee->id)
            ->whereIn('status', ['planning', 'active', 'on_hold'])->get(['id', 'project_code', 'name']);

        $assets = AssetCustodyHistory::with('asset:id,asset_tag,model,manufacturer')
            ->where('assigned_to_id', $employee->id)->whereNull('actual_return_date')->get();

        $futureLeave = LeaveRequest::where('user_id', $employee->id)
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'hold'])
                ->orWhere(fn ($q2) => $q2->whereIn('status', ['approved', 'auto_approved', 'partially_approved', 'approved_pending_proof'])->whereDate('start_date', '>', $lastDay->toDateString())))
            ->get(['id', 'leave_type', 'start_date', 'end_date', 'days_taken', 'status']);

        return [
            'reports' => $reports->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name)])->all(),
            'projects_managed' => $projects->map(fn ($p) => ['id' => $p->id, 'code' => $p->project_code, 'name' => $p->name])->all(),
            'assets_outstanding' => $assets->map(fn ($h) => ['id' => $h->asset_id, 'name' => trim(($h->asset?->asset_tag ?? 'Asset #' . $h->asset_id) . ' ' . ($h->asset?->model ?? ''))])->all(),
            'leave_to_cancel' => $futureLeave->count(),
            'approvals_to_move' => PRTimesheet::where(fn ($q) => $q->where('status', 'pending_l1')->where('level1_approver_id', $employee->id)
                ->orWhere(fn ($q2) => $q2->where('status', 'pending_l2')->where('level2_approver_id', $employee->id)))->count(),
            'open_timesheets' => PRTimesheet::where('user_id', $employee->id)->whereIn('status', ['draft', 'rejected'])->count(),
            'delegations' => ApprovalDelegation::where('is_active', true)->where(fn ($q) => $q->where('original_approver_id', $employee->id)->orWhere('delegate_id', $employee->id))->count(),
            'active_contracts' => Contract::where('user_id', $employee->id)->where('status', 'active')->count(),
            'annual_leave_balance' => (float) $employee->getLeaveBalance('annual'),
            'needs_replacement' => $reports->isNotEmpty() || $projects->isNotEmpty(),
        ];
    }

    /**
     * @return array{ok: bool, status: int, message: string, data?: array, needs?: array}
     */
    public function offboard(User $employee, Carbon $lastDay, User $actor, ?int $replacementId = null, bool $assetsAcknowledged = false, ?string $reason = null): array {
        $lastDay = $lastDay->copy()->startOfDay();

        $fail = fn (string $message, int $status = 422, array $extra = []) =>
            array_merge(['ok' => false, 'status' => $status, 'message' => $message], $extra);

        if ($employee->id === $actor->id) {
            return $fail('You cannot deactivate your own account.');
        }

        if (! $employee->is_active) {
            return $fail('This employee is already deactivated.');
        }

        if (RoleCheck::has($employee, Access::PRIVILEGED_ROLES) && ! RoleCheck::has($actor, ['super_admin'])) {
            return $fail('Only a super admin can deactivate an administrator.', 403);
        }

        if (
            RoleCheck::has($employee, ['super_admin']) &&
            User::role('super_admin')->where('is_active', true)
                ->where('id', '!=', $employee->id)->count() === 0
        ) {
            return $fail('This is the only active super admin. Appoint another before deactivating them.');
        }

        if ($employee->hire_date && $lastDay->lt($employee->hire_date->copy()->startOfDay())) {
            return $fail('The last working day cannot be before the hire date.');
        }

        $preview = $this->preview($employee, $lastDay);
        $needs = [];

        if ($preview['reports']) {
            $needs[] = count($preview['reports']) . ' direct report(s) need a new manager';
        }

        if ($preview['projects_managed']) {
            $needs[] = count($preview['projects_managed']) . ' project(s) need a new project manager';
        }

        if ($needs && ! $replacementId) {
            return $fail(
                'Choose a replacement manager first: ' . implode(' and ', $needs) . '.',
                422,
                ['needs' => $needs]
            );
        }

        if ($replacementId) {
            $replacement = User::find($replacementId);

            $problem = $replacement && $replacement->id === $employee->id
                ? 'The replacement cannot be the person leaving.'
                : $this->managerProblem($replacementId, $employee);

            if ($problem) {
                return $fail($problem);
            }
        }

        if ($preview['assets_outstanding'] && ! $assetsAcknowledged) {
            $names = collect($preview['assets_outstanding'])
                ->pluck('name')->take(5)->implode(', ');

            return $fail(
                "Assets are still assigned ({$names}). Recover them first, or confirm you will follow up.",
                422,
                ['needs' => ['assets']]
            );
        }

        // Determine whether the employee is leaving immediately.
        $finalisedNow = $lastDay->lte(now()->startOfDay());

        $summary = DB::transaction(function () use (
            $employee,
            $lastDay,
            $actor,
            $replacementId,
            $reason,
            $finalisedNow
        ) {
            $moved = [
                'reports' => 0,
                'projects' => 0,
                'approvals' => 0,
                'leave_cancelled' => 0,
                'delegations' => 0,
                'assignments_ended' => 0,
            ];

            // Save replacement manager for the eventual handover.
            $employee->replacement_manager_id = $replacementId;

            // Cancel future leave.
            $moved['leave_cancelled'] = $this->cancelFutureLeave($employee, $lastDay);

            // End project assignments on the last working day.
            $moved['assignments_ended'] = ProjectAssignment::where('user_id', $employee->id)
                ->where(fn ($q) => $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>', $lastDay->toDateString()))
                ->update(['end_date' => $lastDay->toDateString()]);

            $employee->termination_date = $lastDay->toDateString();
            $employee->save();

            // Only perform handover immediately when the employee is leaving now.
            if ($finalisedNow) {

                if ($replacementId) {
                    // Transfer direct reports.
                    $moved['reports'] = User::where('manager_id', $employee->id)
                        ->update(['manager_id' => $replacementId]);

                    // Transfer managed projects.
                    $moved['projects'] = Project::where('project_manager_id', $employee->id)
                        ->whereIn('status', ['planning', 'active', 'on_hold'])
                        ->update(['project_manager_id' => $replacementId]);

                    // Transfer L1 approvals, excluding replacement's own timesheets.
                    $moved['approvals'] += PRTimesheet::where('status', 'pending_l1')
                        ->where('level1_approver_id', $employee->id)
                        ->where('user_id', '!=', $replacementId)
                        ->update(['level1_approver_id' => $replacementId]);
                }

                // Release L2 approvals to the shared approval pool.
                $moved['approvals'] += PRTimesheet::where('status', 'pending_l2')
                    ->where('level2_approver_id', $employee->id)
                    ->update(['level2_approver_id' => null]);

                // Disable delegations involving the departing employee.
                $moved['delegations'] = ApprovalDelegation::where('is_active', true)
                    ->where(fn ($q) => $q->where('original_approver_id', $employee->id)
                        ->orWhere('delegate_id', $employee->id))
                    ->update(['is_active' => false]);
            }

            AuditService::log(
                action: 'EMPLOYEE_OFFBOARDED',
                tableName: 'users',
                recordId: $employee->id,
                oldValues: ['is_active' => true],
                newValues: [
                    'last_day' => $lastDay->toDateString(),
                    'replacement_id' => $replacementId,
                    'reason' => $reason,
                    'moved' => $moved,
                ],
                userId: $actor->id,
                logType: 'success'
            );

            return $moved;
        });

        $name = trim($employee->first_name . ' ' . $employee->last_name);

        if ($replacementId) {
            Notification::create([
                'user_id' => $replacementId,
                'type' => 'EMPLOYEE_HANDOVER',
                'title' => 'Team handover',
                'message' => "{$name} is leaving on {$lastDay->format('d M Y')}. "
                    . "{$summary['reports']} direct report(s), "
                    . "{$summary['projects']} project(s) and "
                    . "{$summary['approvals']} pending approval(s) were moved to you.",
            ]);
        }

        if ($employee->manager_id && (int) $employee->manager_id !== (int) $replacementId) {
            Notification::create([
                'user_id' => $employee->manager_id,
                'type' => 'EMPLOYEE_LEAVING',
                'title' => 'Team member leaving',
                'message' => "{$name} will leave on {$lastDay->format('d M Y')}.",
            ]);
        }

        // Finalise immediately if the last working day has arrived.
        if ($finalisedNow) {
            $this->finalize($employee->fresh());
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => $finalisedNow
                ? 'Employee deactivated.'
                : 'Offboarding scheduled. The account is switched off after ' . $lastDay->format('d M Y') . '.',
            'data' => [
                'id' => $employee->id,
                'name' => $name,
                'last_day' => $lastDay->toDateString(),
                'deactivated' => $finalisedNow,
                'moved' => $summary,
            ],
        ];
    }

    /** Cancel pending requests and approved leave that starts after the last day; return the days. */
    private function cancelFutureLeave(User $employee, Carbon $lastDay): int
    {
        $count = 0;

        $requests = LeaveRequest::where('user_id', $employee->id)
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'hold'])
                ->orWhere(fn ($q2) => $q2->whereIn('status', ['approved', 'auto_approved', 'partially_approved', 'approved_pending_proof'])->whereDate('start_date', '>', $lastDay->toDateString())))
            ->get();

        foreach ($requests as $request) {
            $deducted = in_array($request->status, ['approved', 'auto_approved', 'partially_approved', 'approved_pending_proof'], true);

            if ($deducted && (float) $request->days_taken > 0) {
                $before = (float) $employee->getLeaveBalance($request->leave_type);
                $employee->addLeaveBalance($request->leave_type, (float) $request->days_taken);

                LeaveBalance::forceCreate([
                    'user_id' => $employee->id,
                    'leave_type' => $request->leave_type,
                    'balance_before' => $before,
                    'balance_after' => round($before + (float) $request->days_taken, 2),
                    'adjustment_reason' => 'Leave cancelled: employee leaving',
                    'reference_type' => 'leave_cancellation',
                    'reference_id' => $request->id,
                    'adjusted_at' => now(),
                ]);
            }

            LeaveCalendar::where('leave_request_id', $request->id)->delete();
            $request->status = 'cancelled';
            $request->rejection_reason = 'Employee leaving';
            $request->save();
            $count++;
        }

        return $count;
    }

    /** Switch the account off: no sign-in, no live sessions or tokens, contracts closed. */
    public function finalize(User $employee, ?string $reason = null): void
    {
        DB::transaction(function () use ($employee, $reason) {

            $replacementId = $employee->replacement_manager_id;

            // Complete the delayed handover.
            if ($replacementId) {
                User::where('manager_id', $employee->id)
                    ->update(['manager_id' => $replacementId]);

                Project::where('project_manager_id', $employee->id)
                    ->whereIn('status', ['planning', 'active', 'on_hold'])
                    ->update(['project_manager_id' => $replacementId]);

                PRTimesheet::where('status', 'pending_l1')
                    ->where('level1_approver_id', $employee->id)
                    ->where('user_id', '!=', $replacementId)
                    ->update(['level1_approver_id' => $replacementId]);
            }

            // Release L2 approvals to shared pool.
            PRTimesheet::where('status', 'pending_l2')
                ->where('level2_approver_id', $employee->id)
                ->update(['level2_approver_id' => null]);

            // Disable delegations.
            ApprovalDelegation::where('is_active', true)
                ->where(fn ($q) => $q->where('original_approver_id', $employee->id)
                    ->orWhere('delegate_id', $employee->id))
                ->update(['is_active' => false]);

            // Deactivate employee.
            $employee->is_active = false;
            $employee->save();

            // Revoke API tokens.
            $employee->tokens()->delete();

            try {
                DB::table('sessions')
                    ->where('user_id', $employee->id)
                    ->delete();
            } catch (\Throwable $e) {
                // Sessions are not stored in the database on this install.
            }

            // Terminate contracts.
            Contract::where('user_id', $employee->id)
                ->whereIn('status', ['active', 'pending_signature', 'draft'])
                ->update([
                    'status' => 'terminated',
                    'terminated_at' => now(),
                    'termination_reason' => $reason ?: 'Employment ended',
                ]);

            // Deactivate project assignments.
            ProjectAssignment::where('user_id', $employee->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // Flag former employee assets.
            app(AssetService::class)->flagFormerEmployeeAssets($employee);
        });
    }

    /** Daily: finalise everyone whose last working day has passed. */
    public function applyDueTerminations(?Carbon $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $count = 0;

        User::where('is_active', true)->whereNotNull('termination_date')->whereDate('termination_date', '<', $today->toDateString())
            ->each(function (User $user) use (&$count) {
                $this->finalize($user);
                $count++;
            });

        return $count;
    }

    // ------------------------------------------------------------------
    // Coming back
    // ------------------------------------------------------------------

    public function reactivate(User $employee, User $actor): array
    {
        $lastDay = $employee->termination_date?->copy();

        $employee->is_active = true;
        $employee->termination_date = null;
        $employee->save();

        $gap = $lastDay ? app(LeaveAccrualService::class)->markGapPeriods($employee, $lastDay, now()) : 0;

        AuditService::log(
            action: 'EMPLOYEE_REACTIVATED',
            tableName: 'users',
            recordId: $employee->id,
            oldValues: ['is_active' => false, 'termination_date' => $lastDay?->toDateString()],
            newValues: ['is_active' => true, 'termination_date' => null, 'accrual_gap_periods' => $gap],
            userId: $actor->id,
            logType: 'success'
        );

        return ['gap_periods' => $gap];
    }
}
