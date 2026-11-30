<?php

namespace Tests\Feature\Access;

use App\Models\ApprovalDelegation;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    public function test_manager_can_act_on_a_direct_report_only(): void
    {
        $manager = $this->makeUser('manager');
        $report = $this->makeUser('employee', ['manager_id' => $manager->id]);
        $stranger = $this->makeUser('employee');

        $this->assertTrue(Access::canManageEmployee($manager, $report, 'leave'));
        $this->assertFalse(Access::canManageEmployee($manager, $stranger, 'leave'));
    }

    public function test_nobody_decides_their_own_request(): void
    {
        $director = $this->makeUser('director');

        $this->assertFalse(Access::canManageEmployee($director, $director, 'leave'));
    }

    public function test_org_wide_roles_act_on_everyone(): void
    {
        $employee = $this->makeUser('employee');

        foreach (['director', 'operational_manager', 'admin', 'super_admin'] as $role) {
            $this->assertTrue(Access::canManageEmployee($this->makeUser($role), $employee, 'timesheet'), $role);
        }
    }

    public function test_delegate_acts_for_the_delegator_within_the_module(): void
    {
        $manager = $this->makeUser('manager');
        $delegate = $this->makeUser('manager');
        $report = $this->makeUser('employee', ['manager_id' => $manager->id]);

        ApprovalDelegation::forceCreate([
            'original_approver_id' => $manager->id,
            'delegate_id' => $delegate->id,
            'delegation_type' => 'leave',
            'delegation_modules' => ['leave'],
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertTrue(Access::canManageEmployee($delegate, $report, 'leave'));
        $this->assertFalse(Access::canManageEmployee($delegate, $report, 'timesheet'));
    }

    public function test_expired_or_revoked_delegation_gives_no_access(): void
    {
        $manager = $this->makeUser('manager');
        $delegate = $this->makeUser('manager');
        $report = $this->makeUser('employee', ['manager_id' => $manager->id]);

        ApprovalDelegation::forceCreate([
            'original_approver_id' => $manager->id,
            'delegate_id' => $delegate->id,
            'delegation_type' => 'both',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->subDays(2)->toDateString(),
            'is_active' => true,
        ]);

        $this->assertFalse(Access::canManageEmployee($delegate, $report, 'leave'));
        $this->assertSame([$delegate->id], Access::approverIds($delegate, 'leave'));
    }

    public function test_actsAs_recognises_the_assigned_approver_and_their_delegate(): void
    {
        $approver = $this->makeUser('manager');
        $other = $this->makeUser('manager');

        $this->assertTrue(Access::actsAs($approver, $approver->id, 'timesheet'));
        $this->assertFalse(Access::actsAs($other, $approver->id, 'timesheet'));
        $this->assertFalse(Access::actsAs($other, null, 'timesheet'));
    }
}
