<?php

namespace Tests\Support;

/**
 * The expected access rules for every portal page, written down independently of routes/web.php.
 * If a route is added and not listed here, PortalRouteAccessTest fails on purpose so the new
 * page gets a conscious access decision.
 *
 * director and operational_manager are equivalent in RoleCheck, so wherever one is allowed
 * the other is too.
 */
final class PortalAccess
{
    public const ROLES = ['employee', 'recruiter', 'manager', 'director', 'operational_manager', 'admin', 'super_admin'];

    private const MANAGER_UP = ['manager', 'director', 'operational_manager', 'admin', 'super_admin'];
    private const DIRECTOR_UP = ['director', 'operational_manager', 'admin', 'super_admin'];
    private const ADMIN_ONLY = ['admin', 'super_admin'];
    private const RECRUITER_UP = ['recruiter', 'manager', 'director', 'operational_manager', 'admin', 'super_admin'];

    /** @return list<string>|null null means the route is not in the matrix yet */
    public static function allowedRoles(string $routeName): ?array
    {
        return match (true) {
            $routeName === 'portal.admin.projects' => self::DIRECTOR_UP,
            $routeName === 'portal.admin.leave-reasons' => ['admin', 'super_admin', 'director', 'operational_manager'],
            $routeName === 'portal.manager.half-day-notices' => self::MANAGER_UP,
            $routeName === 'portal.director.delegation' => self::MANAGER_UP,
            $routeName === 'portal.status-preview' => self::ADMIN_ONLY,
            in_array($routeName, ['portal.security', 'portal.smoke-test'], true) => self::ROLES,
            str_starts_with($routeName, 'portal.employee.') => self::ROLES,
            str_starts_with($routeName, 'portal.manager.') => self::MANAGER_UP,
            str_starts_with($routeName, 'portal.director.') => self::DIRECTOR_UP,
            str_starts_with($routeName, 'portal.admin.') => self::ADMIN_ONLY,
            str_starts_with($routeName, 'portal.recruiter.') => self::RECRUITER_UP,
            default => null,
        };
    }

    /**
     * Every GET page under the portal that takes no URL parameter, as [route name => uri].
     * 'portal.dashboard' is excluded because it only redirects (covered in SessionFlowTest).
     *
     * @return array<string, string>
     */
    public static function portalPages(): array
    {
        $pages = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (! $name || ! str_starts_with($name, 'portal.')) {
                continue;
            }

            if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{')) {
                continue;
            }

            if ($name === 'portal.dashboard') {
                continue;
            }

            $pages[$name] = $route->uri();
        }

        ksort($pages);

        return $pages;
    }
}
