<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveConfig;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\IsolatesSideEffects;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

abstract class SickLeaveCase extends TestCase
{
    use RefreshDatabase, MakesFixtures, IsolatesSideEffects;

    protected User $manager;
    protected User $employee;
    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolateSideEffects();
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(10, 0));
        $this->manager = $this->makeUser('manager');
        $this->outsider = $this->makeUser('manager');
        $this->employee = $this->makeUser('employee', [
            'manager_id' => $this->manager->id,
            'hire_date' => '2020-01-01',
            'employee_type' => 'pr',
            'leave_balance_sick' => 10,
            'leave_balance_annual' => 21,
        ]);
        LeaveConfig::forceCreate([
            'leave_type' => 'sick',
            'approval_type' => 'hybrid',
            'auto_approve_max_days' => 2,
            'requires_proof_after' => 2,
            'requires_attachment' => false,
            'min_days_attachment' => 3,
        ]);
    }

    protected function applySick(string $end, ?UploadedFile $file = null): LeaveRequest
    {
        Sanctum::actingAs($this->employee, ['*']);
        $data = [
            'leave_type' => 'sick',
            'start_date' => '2026-12-21',
            'end_date' => $end,
            'reason' => 'QA-Sick leave test',
        ];
        if ($file) {
            $data['attachment'] = $file;
        }
        $this->postJson('/api/v1/leave/apply', $data)->assertCreated();

        return LeaveRequest::where('user_id', $this->employee->id)->sole();
    }

    protected function approve(LeaveRequest $leave): void
    {
        Sanctum::actingAs($this->manager, ['*']);
        $this->postJson('/api/v1/leave/approve', ['leave_request_id' => $leave->id])->assertOk();
        $leave->refresh();
    }
}
