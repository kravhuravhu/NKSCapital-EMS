<?php

namespace Tests\Feature\Employees;

use App\Models\ApprovalDelegation;
use App\Models\Contract;
use App\Models\LeaveBalance;
use App\Models\LeaveCalendar;
use App\Models\LeaveConfig;
use App\Models\LeaveRequest;
use App\Services\EmployeeLifecycleService;
use App\Services\LeaveAccrualService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class EmployeeLifecycleTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): EmployeeLifecycleService
    {
        return new EmployeeLifecycleService();
    }

    private function leaver(array $attrs = [])
    {
        return $this->makeUser('manager', array_merge(['employee_type' => 'pr', 'hire_date' => '2020-01-01'], $attrs));
    }

    // ---- manager rules ----

    public function test_manager_must_be_active_and_hold_a_manager_role(): void
    {
        $employee = $this->makeUser();
        $inactive = $this->makeUser('manager', ['is_active' => false]);
        $plain = $this->makeUser('employee');
        $good = $this->makeUser('manager');

        $s = $this->service();

        $this->assertNull($s->managerProblem(null));
        $this->assertNotNull($s->managerProblem($inactive->id));
        $this->assertNotNull($s->managerProblem($plain->id));
        $this->assertNull($s->managerProblem($good->id, $employee));
        $this->assertStringContainsString('own manager', $s->managerProblem($employee->id, $employee));
    }

    public function test_a_reporting_loop_is_refused(): void
    {
        $boss = $this->makeUser('manager');
        $team = $this->makeUser('manager', ['manager_id' => $boss->id]);

        // Making the boss report to their own report would close a loop
        $this->assertStringContainsString('loop', $this->service()->managerProblem($team->id, $boss));
    }

    // ---- leaving ----

    public function test_reports_need_a_replacement_before_someone_can_leave(): void
    {
        $actor = $this->makeUser('admin');
        $leaver = $this->leaver();
        $this->makeUser('employee', ['manager_id' => $leaver->id]);

        $result = $this->service()->offboard($leaver, now()->startOfDay(), $actor);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('replacement', $result['message']);
        $this->assertTrue($leaver->fresh()->is_active);
    }

    public function test_leaving_moves_reports_approvals_and_delegations_and_switches_the_account_off(): void
    {
        $actor = $this->makeUser('admin');
        $leaver = $this->leaver();
        $replacement = $this->makeUser('manager');
        $report = $this->makeUser('employee', ['manager_id' => $leaver->id]);
        $submitter = $this->makeUser('employee');

        $sheet = $this->makeTimesheet($submitter, '2026-11-01', 'pending_l1');
        $sheet->forceFill(['level1_approver_id' => $leaver->id])->save();

        ApprovalDelegation::forceCreate([
            'original_approver_id' => $leaver->id, 'delegate_id' => $replacement->id, 'delegation_type' => 'both',
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'is_active' => true,
        ]);

        Contract::forceCreate(['user_id' => $leaver->id, 'file_path' => 'c.pdf', 'effective_date' => '2020-01-01', 'status' => 'active']);
        $token = $leaver->createToken('test');

        $result = $this->service()->offboard($leaver, now()->startOfDay(), $actor, $replacement->id);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame($replacement->id, $report->fresh()->manager_id);
        $this->assertSame($replacement->id, $sheet->fresh()->level1_approver_id);
        $this->assertSame(0, ApprovalDelegation::where('is_active', true)->count());

        $left = $leaver->fresh();
        $this->assertFalse((bool) $left->is_active);
        $this->assertSame(0, $left->tokens()->count());
        $this->assertSame('terminated', Contract::where('user_id', $leaver->id)->first()->status);
    }

    public function test_a_future_last_day_keeps_the_account_until_the_day_passes(): void
    {
        $actor = $this->makeUser('admin');
        $leaver = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01']);
        $lastDay = now()->addDays(10)->startOfDay();

        $result = $this->service()->offboard($leaver, $lastDay, $actor);

        $this->assertTrue($result['ok']);
        $this->assertTrue((bool) $leaver->fresh()->is_active);
        $this->assertSame($lastDay->toDateString(), $leaver->fresh()->termination_date->toDateString());

        $this->assertSame(0, $this->service()->applyDueTerminations(now()));
        $this->assertSame(1, $this->service()->applyDueTerminations($lastDay->copy()->addDay()));
        $this->assertFalse((bool) $leaver->fresh()->is_active);
    }

    public function test_future_leave_is_cancelled_and_the_days_go_back_to_the_balance(): void
    {
        $actor = $this->makeUser('admin');
        $leaver = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01']);
        $start = now()->addDays(20)->toDateString();

        $request = LeaveRequest::forceCreate([
            'user_id' => $leaver->id, 'leave_type' => 'annual', 'start_date' => $start, 'end_date' => $start, 'days_taken' => 1, 'status' => 'approved',
        ]);
        LeaveCalendar::forceCreate(['user_id' => $leaver->id, 'leave_date' => $start, 'leave_type' => 'annual', 'leave_request_id' => $request->id, 'is_approved' => true]);
        $leaver->forceFill(['leave_balance_annual' => 5])->save();

        $this->service()->offboard($leaver, now()->startOfDay(), $actor);

        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertSame(0, LeaveCalendar::where('leave_request_id', $request->id)->count());
        $this->assertEquals(6, $leaver->fresh()->leave_balance_annual);
        $this->assertSame('leave_cancellation', LeaveBalance::where('user_id', $leaver->id)->first()->reference_type);
    }

    public function test_guards(): void
    {
        $admin = $this->makeUser('admin');
        $other = $this->makeUser('admin');
        $s = $this->service();

        $this->assertStringContainsString('own account', $s->offboard($admin, now(), $admin)['message']);
        $this->assertStringContainsString('super admin', $s->offboard($other, now(), $admin)['message']);

        $superOnly = $this->makeUser('super_admin');
        Role::findOrCreate('super_admin', 'web');
        $superOnly->assignRole('super_admin');
        $actor = $this->makeUser('super_admin');
        Role::findOrCreate('super_admin', 'web');

        $this->assertStringContainsString('only active super admin', $s->offboard($superOnly, now(), $actor)['message']);
    }

    // ---- coming back and joining ----

    public function test_a_rehire_is_not_back_paid_for_the_time_away(): void
    {
        LeaveConfig::forceCreate([
            'leave_type' => 'annual', 'accrual_rate' => 1.25, 'accrual_frequency' => 'monthly', 'default_entitlement' => 15,
            'is_accruable' => true, 'is_carryover_allowed' => true, 'max_carryover' => 5, 'is_infinite_balance' => false,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-15'));

        $user = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01', 'is_active' => false, 'termination_date' => '2026-09-30']);

        $this->service()->reactivate($user, $this->makeUser('admin'));
        app(LeaveAccrualService::class)->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-01-01'));

        $periods = LeaveBalance::where('user_id', $user->id)->pluck('balance_after', 'accrual_period')->all();

        $this->assertArrayHasKey('2026-10', $periods);
        $this->assertArrayHasKey('2026-11', $periods);
        // Only the months worked before they left were paid (Jan to Sep), not October and November
        $this->assertEquals(11.25, $user->fresh()->leave_balance_annual);
    }

    public function test_opening_balances_skip_accruing_types_and_are_not_given_twice(): void
    {
        LeaveConfig::forceCreate(['leave_type' => 'annual', 'accrual_rate' => 1.25, 'accrual_frequency' => 'monthly', 'default_entitlement' => 15, 'is_accruable' => true, 'is_infinite_balance' => false]);
        LeaveConfig::forceCreate(['leave_type' => 'sick', 'accrual_rate' => 0, 'accrual_frequency' => 'none', 'default_entitlement' => 10, 'is_accruable' => false, 'is_infinite_balance' => false]);

        $user = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2026-12-01']);
        $service = app(LeaveAccrualService::class);

        $given = $service->initialBalances($user);
        $service->initialBalances($user->fresh());

        $this->assertSame(['sick' => 10.0], $given);
        $this->assertEquals(0, $user->fresh()->leave_balance_annual);
        $this->assertEquals(10, $user->fresh()->leave_balance_sick);
        $this->assertSame(1, LeaveBalance::where('user_id', $user->id)->count());
    }

    public function test_a_leavers_final_part_month_is_still_accrued(): void
    {
        LeaveConfig::forceCreate(['leave_type' => 'annual', 'accrual_rate' => 1.25, 'accrual_frequency' => 'monthly', 'default_entitlement' => 15, 'is_accruable' => true, 'is_infinite_balance' => false]);
        $user = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01', 'is_active' => false, 'termination_date' => '2026-11-15']);

        app(LeaveAccrualService::class)->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));

        $this->assertEquals(0.63, $user->fresh()->leave_balance_annual);   // 15 of 30 days
    }
}
