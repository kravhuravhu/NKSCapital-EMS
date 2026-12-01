<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveBalance;
use App\Models\LeaveConfig;
use App\Services\LeaveAccrualService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class LeaveAccrualTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        LeaveConfig::forceCreate([
            'leave_type' => 'annual',
            'accrual_rate' => 1.25,
            'accrual_frequency' => 'monthly',
            'default_entitlement' => 15,
            'is_accruable' => true,
            'is_carryover_allowed' => true,
            'max_carryover' => 5,
            'is_infinite_balance' => false,
        ]);
    }

    private function employee(array $attrs = [])
    {
        return $this->makeUser('employee', array_merge(['employee_type' => 'pr', 'hire_date' => '2020-01-01'], $attrs));
    }

    private function service(): LeaveAccrualService
    {
        return new LeaveAccrualService();
    }

    public function test_it_refuses_to_run_without_a_start_date(): void
    {
        $this->employee();

        $this->expectException(\RuntimeException::class);
        $this->service()->run(Carbon::parse('2026-12-01'));
    }

    public function test_a_completed_month_is_credited_once(): void
    {
        $user = $this->employee();

        $first = $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));
        $again = $this->service()->run(Carbon::parse('2026-12-01'));

        $this->assertEquals(1.25, $first['credited']);
        $this->assertSame(0, $again['periods']);
        $this->assertEquals(1.25, $user->fresh()->leave_balance_annual);

        $row = LeaveBalance::where('user_id', $user->id)->first();
        $this->assertSame('accrual', $row->reference_type);
        $this->assertSame('2026-11', $row->accrual_period);
    }

    public function test_a_missed_night_is_caught_up_on_the_next_run(): void
    {
        $user = $this->employee();

        $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));
        $this->service()->run(Carbon::parse('2027-02-01'));   // December and January both completed

        $this->assertEquals(3.75, $user->fresh()->leave_balance_annual);
        $this->assertSame(3, LeaveBalance::where('user_id', $user->id)->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $user = $this->employee();

        $result = $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'), true);

        $this->assertEquals(1.25, $result['credited']);
        $this->assertEquals(0, $user->fresh()->leave_balance_annual);
        $this->assertSame(0, LeaveBalance::count());
        $this->assertNull($this->service()->storedAnchor());
    }

    public function test_a_mid_month_hire_is_pro_rated(): void
    {
        $user = $this->employee(['hire_date' => '2026-11-16']);   // 15 of 30 days

        $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));

        $this->assertEquals(0.63, $user->fresh()->leave_balance_annual);
    }

    public function test_the_entitlement_plus_carry_over_is_a_ceiling(): void
    {
        $user = $this->employee();
        $user->forceFill(['leave_balance_annual' => 19.5])->save();

        $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));

        $this->assertEquals(20.0, $user->fresh()->leave_balance_annual);   // 15 + 5
    }

    public function test_nothing_accrues_after_termination(): void
    {
        $user = $this->employee(['termination_date' => '2026-10-31']);

        $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));

        $this->assertEquals(0, $user->fresh()->leave_balance_annual);
    }

    public function test_reconcile_finds_and_fixes_a_drifted_balance(): void
    {
        $user = $this->employee();
        $this->service()->run(Carbon::parse('2026-12-01'), Carbon::parse('2026-11-01'));
        DB::table('users')->where('id', $user->id)->update(['leave_balance_annual' => 99]);

        $found = $this->service()->reconcile();
        $this->assertCount(1, $found['mismatches']);
        $this->assertEquals(99, $user->fresh()->leave_balance_annual);

        $fixed = $this->service()->reconcile(true);
        $this->assertSame(1, $fixed['fixed']);
        $this->assertEquals(1.25, $user->fresh()->leave_balance_annual);
    }

    public function test_year_end_forfeits_only_the_excess_and_only_once(): void
    {
        $user = $this->employee();
        $user->forceFill(['leave_balance_annual' => 12])->save();

        $dry = $this->service()->yearEnd(2026, false);
        $this->assertEquals(7, $dry['forfeited']);
        $this->assertEquals(12, $user->fresh()->leave_balance_annual);

        $this->service()->yearEnd(2026, true);
        $this->assertEquals(5, $user->fresh()->leave_balance_annual);
        $this->assertSame('year_end_forfeit', LeaveBalance::where('user_id', $user->id)->first()->reference_type);

        $this->assertSame([], $this->service()->yearEnd(2026, true)['rows']);
    }
}