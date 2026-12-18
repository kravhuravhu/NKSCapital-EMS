<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveCalendar;
use App\Models\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;

class SickLeaveApprovalTest extends SickLeaveCase
{
    public static function shortAbsences(): array
    {
        return [
            'one working day' => ['2026-12-21', 1],
            'two working days' => ['2026-12-22', 2],
        ];
    }

    #[DataProvider('shortAbsences')]
    public function test_short_sick_leave_is_paid_once_and_acknowledgement_is_scoped(string $end, int $days): void
    {
        $leave = $this->applySick($end);
        $this->assertSame('auto_approved', $leave->status);
        $this->assertNotNull($leave->acknowledgement_due_at);
        $this->assertFalse($leave->requires_proof);
        $this->assertNull($leave->proof_upload_deadline);
        $this->assertSame($days, LeaveCalendar::where('leave_request_id', $leave->id)
            ->where('is_approved', true)->count());
        $this->assertSame(10.0 - $days, $this->employee->fresh()->getLeaveBalance('sick'));
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->manager->id,
            'reference_id' => $leave->id,
            'title' => 'Acknowledge sick leave',
        ]);

        $url = "/api/v1/leave/{$leave->id}/acknowledge";
        $this->postJson($url)->assertForbidden();
        Sanctum::actingAs($this->outsider, ['*']);
        $this->postJson($url)->assertForbidden();
        $this->assertNull($leave->fresh()->acknowledged_at);
        Sanctum::actingAs($this->manager, ['*']);
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();
        $leave->refresh();
        $this->assertSame('auto_approved', $leave->status);
        $this->assertNotNull($leave->acknowledged_at);
        $this->assertEquals($this->manager->id, $leave->acknowledged_by);
        $this->assertSame(1, Notification::where('reference_id', $leave->id)
            ->where('user_id', $this->employee->id)->where('title', 'Sick leave acknowledged')->count());
        $this->assertSame(10.0 - $days, $this->employee->fresh()->getLeaveBalance('sick'));
        $this->assertSame(21.0, $this->employee->fresh()->getLeaveBalance('annual'));
    }

    public function test_three_days_without_proof_need_manual_preapproval_and_cannot_be_acknowledged(): void
    {
        $leave = $this->applySick('2026-12-23');
        $this->assertSame('pending', $leave->status);
        $this->assertNull($leave->acknowledgement_due_at);
        $this->assertSame(10.0, $this->employee->fresh()->getLeaveBalance('sick'));
        $payload = ['leave_request_id' => $leave->id];
        $this->postJson('/api/v1/leave/approve', $payload)->assertForbidden();
        Sanctum::actingAs($this->outsider, ['*']);
        $this->postJson('/api/v1/leave/approve', $payload)->assertForbidden();
        $this->approve($leave);
        $this->assertSame('approved_pending_proof', $leave->status);
        $this->assertNotNull($leave->proof_upload_deadline);
        $this->assertTrue($leave->requires_proof);
        $this->postJson("/api/v1/leave/{$leave->id}/acknowledge")->assertUnprocessable();
        $this->postJson('/api/v1/leave/approve', $payload)->assertUnprocessable();
        $this->assertSame(7.0, $this->employee->fresh()->getLeaveBalance('sick'));
    }
}
