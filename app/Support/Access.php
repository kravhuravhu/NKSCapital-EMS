<?php

namespace App\Support;

use App\Models\ApprovalDelegation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One place that answers "may this person act on that employee's records?".
 *
 * Org-wide roles (admin, super_admin, director, operational_manager) act on everyone.
 * A manager acts on the employees who report to them, or who sit on a project they
 * manage. Either of those can be handed to someone else through an active delegation.
 * Nobody decides their own requests.
 */
class Access
{
    public const ORG_WIDE = ['super_admin', 'admin', 'director', 'operational_manager'];

    public static function canAdministerProjects(?User $user): bool
    {
        return RoleCheck::has($user, ['admin', 'super_admin']);
    }

    // Manager endpoints still enforce ownership and direct-report checks.
    public static function canManageOwnProjects(?User $user): bool
    {
        return self::canAdministerProjects($user)
            || (!self::isOrgWide($user) && RoleCheck::has($user, ['manager']));
    }

    public static function isOrgWide(?User $user): bool
    {
        return RoleCheck::has($user, self::ORG_WIDE);
    }

    /**
     * The actor's own id plus the ids of everyone who has an active delegation
     * to the actor for this module ('leave' or 'timesheet').
     */
    public static function approverIds(User $actor, string $module): array
    {
        $delegators = ApprovalDelegation::active()
            ->where('delegate_id', $actor->id)
            ->get()
            ->filter(fn ($d) => $d->coversModule($module))
            ->pluck('original_approver_id')
            ->all();

        return array_values(array_unique(array_merge([$actor->id], $delegators)));
    }

    /** Is this approver id the actor, or someone the actor currently covers for? */
    public static function actsAs(User $actor, ?int $approverId, string $module): bool
    {
        return $approverId !== null && in_array((int) $approverId, self::approverIds($actor, $module), true);
    }

    public static function canManageEmployee(User $actor, User|int $employee, string $module): bool
    {
        $employee = $employee instanceof User ? $employee : User::with('project')->find($employee);

        if (! $employee || $employee->id === $actor->id) {
            return false;
        }

        if (self::isOrgWide($actor)) {
            return true;
        }

        $ids = self::approverIds($actor, $module);

        return in_array((int) $employee->manager_id, $ids, true)
            || in_array((int) ($employee->project?->project_manager_id), $ids, true)
            || $employee->projectAssignments()
                ->where('is_active', true)
                ->whereHas('project', fn ($project) => $project->whereIn('project_manager_id', $ids))
                ->exists();
    }

    /** People who run assets: register, loan, return, write off. Managers only see their own team's assets. */
    public static function canAdministerAssets(?User $user): bool
    {
        return RoleCheck::has($user, ['super_admin', 'admin', 'director', 'operational_manager']);
    }

    /** Roles only a super admin may hand out or take away. */
    public const PRIVILEGED_ROLES = ['super_admin', 'admin'];

    public static function canGrantRole(User $actor, string $role): bool
    {
        if (in_array($role, self::PRIVILEGED_ROLES, true)) {
            return RoleCheck::has($actor, ['super_admin']);
        }

        return RoleCheck::has($actor, ['admin', 'super_admin']);
    }

    /** Limit a query to the employees the actor may act on. Own rows are always excluded. */
    public static function scopeToTeam(Builder $query, User $actor, string $module, string $userRelation = 'user'): Builder
    {
        $query->whereHas($userRelation, fn ($u) => $u->where('users.id', '!=', $actor->id));

        if (self::isOrgWide($actor)) {
            return $query;
        }

        $ids = self::approverIds($actor, $module);

        return $query->whereHas($userRelation, function ($u) use ($ids) {
            $u->where(function ($w) use ($ids) {
                $w->whereIn('users.manager_id', $ids)
                  ->orWhereHas('project', fn ($p) => $p->whereIn('projects.project_manager_id', $ids))
                  ->orWhereHas('projectAssignments', fn ($assignment) => $assignment
                      ->where('is_active', true)
                      ->whereHas('project', fn ($p) => $p->whereIn('projects.project_manager_id', $ids)));
            });
        });
    }
}
