<?php

namespace Tests\Unit;

use App\Support\RouteRole;
use PHPUnit\Framework\TestCase;

class RouteRoleTest extends TestCase
{
    public function test_every_role_maps_to_the_expected_route_group(): void
    {
        $expected = [
            'super_admin' => 'admin',
            'admin' => 'admin',
            'director' => 'director',
            'operational_manager' => 'director',
            'manager' => 'manager',
            'recruiter' => 'recruiter',
            'employee' => 'employee',
        ];

        foreach ($expected as $role => $group) {
            $this->assertSame($group, RouteRole::groupFor($role), $role);
        }
    }

    public function test_unknown_or_missing_role_falls_back_to_employee(): void
    {
        $this->assertSame('employee', RouteRole::groupFor(null));
        $this->assertSame('employee', RouteRole::groupFor(''));
        $this->assertSame('employee', RouteRole::groupFor('janitor'));
    }

    public function test_priority_runs_from_super_admin_down_to_employee(): void
    {
        $order = ['super_admin', 'admin', 'director', 'operational_manager', 'manager', 'recruiter', 'employee'];

        for ($i = 0; $i < count($order) - 1; $i++) {
            $this->assertGreaterThan(
                RouteRole::PRIORITY[$order[$i + 1]],
                RouteRole::PRIORITY[$order[$i]],
                "{$order[$i]} must outrank {$order[$i + 1]}"
            );
        }
    }

    public function test_every_mapped_role_has_a_priority_and_a_known_group(): void
    {
        $groups = ['admin', 'director', 'manager', 'recruiter', 'employee'];

        foreach (RouteRole::GROUP_MAP as $role => $group) {
            $this->assertArrayHasKey($role, RouteRole::PRIORITY, "{$role} has no priority");
            $this->assertContains($group, $groups, "{$role} maps to unknown group {$group}");
        }

        $this->assertSame(array_keys(RouteRole::GROUP_MAP), array_keys(RouteRole::PRIORITY));
    }
}
