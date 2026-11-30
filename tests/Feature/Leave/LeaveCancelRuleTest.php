<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class LeaveCancelRuleTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    private function request(string $start, string $status): LeaveRequest
    {
        return LeaveRequest::forceCreate([
            'user_id' => $this->makeUser()->id,
            'leave_type' => 'annual',
            'start_date' => $start,
            'end_date' => $start,
            'days_taken' => 1,
            'status' => $status,
        ]);
    }

    public function test_leave_starting_in_three_days_can_be_cancelled(): void
    {
        $leave = $this->request(now()->addDays(3)->toDateString(), 'approved');

        $this->assertTrue($leave->canCancel());
        $this->assertFalse($leave->isLateCancellation());
    }

    public function test_leave_starting_tomorrow_cannot_be_cancelled(): void
    {
        $leave = $this->request(now()->addDay()->toDateString(), 'approved');

        $this->assertFalse($leave->canCancel());
        $this->assertTrue($leave->isLateCancellation());
    }

    public function test_leave_that_already_started_is_a_late_cancellation(): void
    {
        $leave = $this->request(now()->subDays(2)->toDateString(), 'approved');

        $this->assertFalse($leave->canCancel());
        $this->assertTrue($leave->isLateCancellation());
    }

    public function test_held_requests_can_be_cancelled_and_rejected_ones_cannot(): void
    {
        $this->assertTrue($this->request(now()->addDays(5)->toDateString(), 'hold')->canCancel());
        $this->assertFalse($this->request(now()->addDays(5)->toDateString(), 'rejected')->canCancel());
    }
}
