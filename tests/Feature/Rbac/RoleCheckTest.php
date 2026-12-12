<?php

namespace Tests\Feature\Rbac;

use App\Support\RoleCheck;
use App\Support\RouteRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class RoleCheckTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_no_user_never_has_a_role(): void
    {
        $this->assertFalse(RoleCheck::has(null, ['employee']));
    }

    public function test_an_empty_requirement_is_open_to_any_signed_in_user(): void
    {
        $this->assertTrue(RoleCheck::has($this->makeUser('employee'), []));
    }

    public function test_matches_on_the_users_role_column(): void
    {
        $manager = $this->makeUser('manager');

        $this->assertTrue(RoleCheck::has($manager, ['manager']));
        $this->assertTrue(RoleCheck::has($manager, ['employee', 'manager']));
        $this->assertFalse(RoleCheck::has($manager, ['admin', 'super_admin']));
    }

    public function test_an_employee_cannot_pass_a_manager_or_admin_check(): void
    {
        $employee = $this->makeUser('employee');

        $this->assertFalse(RoleCheck::has($employee, ['manager', 'director', 'admin', 'super_admin']));
    }

    public function test_director_and_operational_manager_are_equivalent_both_ways(): void
    {
        $director = $this->makeUser('director');
        $ops = $this->makeUser('operational_manager');

        $this->assertTrue(RoleCheck::has($director, ['operational_manager']));
        $this->assertTrue(RoleCheck::has($ops, ['director']));
        $this->assertFalse(RoleCheck::has($ops, ['manager']));
        $this->assertFalse(RoleCheck::has($director, ['admin']));
    }

    public function test_a_spatie_role_counts_even_when_the_column_says_employee(): void
    {
        Role::findOrCreate('manager', 'web');

        $user = $this->makeUser('employee');
        $user->assignRole('manager');

        $this->assertTrue(RoleCheck::has($user->fresh(), ['manager']));
    }

    public function test_dashboard_route_per_role(): void
    {
        $expected = [
            'employee' => 'portal.employee.dashboard',
            'recruiter' => 'portal.recruiter.dashboard',
            'manager' => 'portal.manager.dashboard',
            'director' => 'portal.director.dashboard',
            'operational_manager' => 'portal.director.dashboard',
            'admin' => 'portal.admin.dashboard',
            'super_admin' => 'portal.admin.dashboard',
        ];

        foreach ($expected as $role => $route) {
            $this->assertSame($route, RouteRole::dashboardRouteForUser($this->makeUser($role)), $role);
        }
    }

    public function test_the_highest_role_wins_when_a_user_has_several(): void
    {
        Role::findOrCreate('admin', 'web');

        $user = $this->makeUser('employee');
        $user->assignRole('admin');

        $this->assertSame('admin', RouteRole::groupForUser($user->fresh()));
    }
}
