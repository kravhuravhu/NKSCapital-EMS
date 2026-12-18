<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveConfig;
use App\Models\Notification;
use App\Services\LeaveProofService;
use Carbon\Carbon;

class SickLeaveSettlementTest extends SickLeaveCase
{
    private function tick(string $date): void
    {
        $this->travelTo(Carbon::parse($date, 'Africa/Johannesburg')->timezone(config('app.timezone')));
        $service = app(LeaveProofService::class);
        $service->sendDueReminders();
        $service->sendDueReminders();
    }

    public function test_reminders_and_conversion_are_idempotent(): void
    {
        LeaveConfig::forceCreate(['leave_type' => 'unpaid', 'is_infinite_balance' => true]);
        $leave = $this->applySick('2026-12-23');
        $this->approve($leave);
        $this->tick('2026-12-23 16:00');
        $this->assertSame(0, $leave->fresh()->proof_reminder_count);
        foreach ([24, 25, 26, 27, 28, 29] as $day) {
            foreach ([8, 12, 16] as $hour) {
                if ($day === 29 && $hour === 16) {
                    break;
                }
                $this->tick(sprintf('2026-12-%02d %02d:00', $day, $hour));
            }
        }
        $this->assertSame(8, $leave->fresh()->proof_reminder_count);
        foreach ([$this->employee, $this->manager] as $recipient) {
            $this->assertSame(8, Notification::where('user_id', $recipient->id)
                ->where('reference_id', $leave->id)->whereIn('type', [
                    'LEAVE_PROOF_REMINDER', 'LEAVE_PROOF_WARNING',
                    'LEAVE_PROOF_REMINDER_MANAGER', 'LEAVE_PROOF_WARNING_MANAGER',
                ])->count());
        }
        $this->tick('2026-12-29 13:00');
        $this->assertSame('converted_to_unpaid', $leave->fresh()->status);
        $this->assertSame(3, $leave->calendarEntries()->where('leave_type', 'unpaid')->count());
        $this->assertSame(10.0, $this->employee->fresh()->getLeaveBalance('sick'));
        $this->assertSame(21.0, $this->employee->fresh()->getLeaveBalance('annual'));
    }

    public function test_pending_manager_review_never_converts(): void
    {
        $leave = $this->applySick('2026-12-23');
        $this->approve($leave);
        $this->tick('2026-12-24 08:00');
        app(LeaveProofService::class)->markProofUploaded($leave, 'QA-proof.pdf', hash('sha256', 'QA-proof'));
        $this->tick('2026-12-29 13:00');
        $this->assertSame('approved_pending_proof', $leave->fresh()->status);
        $this->assertSame(1, $leave->fresh()->proof_reminder_count);
        $this->assertSame(7.0, $this->employee->fresh()->getLeaveBalance('sick'));
    }
}
