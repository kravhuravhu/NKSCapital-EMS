<?php

namespace Tests\Feature\Rbac;

use Illuminate\Support\Facades\Route;
use Tests\Support\PortalAccess;
use Tests\TestCase;

/**
 * config/portal-nav.php decides which links a role SEES; routes/web.php decides what a role
 * may OPEN. A link a role can see but not open is a dead end, so the two must agree.
 */
class PortalNavConsistencyTest extends TestCase
{
    public function test_every_nav_link_points_at_a_real_route(): void
    {
        $missing = [];

        foreach ($this->items() as $item) {
            if (! Route::has($item['route'])) {
                $missing[] = "{$item['label']} -> {$item['route']}";
            }
        }

        $this->assertSame([], $missing, "Nav links with no matching route:\n" . implode("\n", $missing));
    }

    public function test_no_role_is_shown_a_link_it_cannot_open(): void
    {
        $deadEnds = [];

        foreach ($this->items() as $item) {
            $allowed = $item['route'] === 'portal.dashboard'
                ? PortalAccess::ROLES
                : PortalAccess::allowedRoles($item['route']);

            if ($allowed === null) {
                $deadEnds[] = "{$item['route']} is not in the access matrix";
                continue;
            }

            foreach ($item['roles'] ?? [] as $role) {
                if (! in_array($role, $allowed, true)) {
                    $deadEnds[] = "{$role} sees '{$item['label']}' but is blocked from {$item['route']}";
                }
            }
        }

        $this->assertSame([], $deadEnds, "\n" . implode("\n", $deadEnds));
    }

    public function test_every_role_has_at_least_a_dashboard_link(): void
    {
        foreach (PortalAccess::ROLES as $role) {
            $has = collect($this->items())->contains(
                fn ($item) => $item['route'] === 'portal.dashboard' && in_array($role, $item['roles'] ?? [], true)
            );

            $this->assertTrue($has, "{$role} has no Dashboard link in config/portal-nav.php");
        }
    }

    /** @return list<array<string, mixed>> */
    private function items(): array
    {
        $items = [];

        foreach (config('portal-nav.groups', []) as $group) {
            foreach ($group['items'] ?? [] as $item) {
                $items[] = $item;
            }
        }

        $this->assertNotEmpty($items, 'config/portal-nav.php has no items');

        return $items;
    }
}
