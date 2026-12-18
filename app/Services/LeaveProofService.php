<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeaveCalendar;
use App\Models\LeaveConfig;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LeaveProofService
{
    /**
     * Send reminders for all leave requests pending proof that are past due for a reminder.
     * Called by scheduled command.
     */
    public function sendDueReminders(): array
    {
        $sent = ['employee' => 0, 'manager' => 0, 'warnings' => 0, 'conversions' => 0];
        $clock = app(LeaveProofClock::class);
        $now = now();
        $slot = $clock->slot($now);
        if (!$slot) {
            return $sent;
        }

        $ids = LeaveRequest::query()->select('id')
            ->where(function ($query) use ($slot, $now) {
                $query->where(function ($q) use ($now) {
                    $q->pendingProof()->whereNotNull('proof_upload_deadline')
                        ->whereNull('proof_uploaded_at')->whereNull('attachment_path')
                        ->where('end_date', '<', $now->copy()->timezone(LeaveProofClock::ZONE)->toDateString());
                })->orWhere(function ($q) use ($slot, $now) {
                    $q->where('status', 'auto_approved')->where('leave_type', 'sick')
                        ->where('acknowledgement_due_at', '<=', $now)->whereNull('acknowledged_at')
                        ->where(fn ($last) => $last->whereNull('last_ack_reminder_at')
                            ->orWhere('last_ack_reminder_at', '<', $slot));
                });
            })->lazyById(100);

        foreach ($ids as $candidate) {
            // Re-read after acquiring the lock. Other workers, cancellation and upload
            // can all change the row between the initial scan and this transaction.
            try {
                $counts = DB::transaction(function () use ($candidate, $slot, $now, $clock) {
                    $leave = LeaveRequest::lockForUpdate()->find($candidate->id);
                    if (!$leave) {
                        return [];
                    }
                    if ($leave->status === 'auto_approved' && $leave->leave_type === 'sick'
                        && $leave->acknowledgement_due_at && $leave->acknowledgement_due_at->lte($now)
                        && !$leave->acknowledged_at && !$leave->last_ack_reminder_at?->gte($slot)) {
                        $manager = $leave->user->manager;
                        if (!$manager) {
                            return [];
                        }
                        Notification::create([
                            'user_id' => $manager->id,
                            'type' => 'LEAVE_ACK_REMINDER',
                            'title' => 'Acknowledge sick leave',
                            'message' => "Please acknowledge auto-approved sick leave for {$leave->user->full_name} ({$this->dates($leave)}).",
                            'action_url' => '/portal/manager/pending-leave',
                            'action_label' => 'Acknowledge',
                            'reference_id' => $leave->id,
                            'reference_type' => LeaveRequest::class,
                        ]);
                        $leave->last_ack_reminder_at = $now;
                        $leave->save();

                        return ['manager' => 1];
                    }
                    if (!$leave->isPendingProof() || $leave->hasProof() || !$leave->proof_upload_deadline
                        || $leave->converted_to_unpaid_at || $now->lt($clock->returnAt($leave->end_date))) {
                        return [];
                    }
                    $config = LeaveConfig::where('leave_type', $leave->leave_type)->first();
                    if (!$config) {
                        return [];
                    }
                    if ($leave->leave_type === 'sick') {
                        // A newly declared holiday may extend the window, never shorten it.
                        $minimum = $clock->deadline($leave->end_date, $leave->approved_at ?? $leave->created_at ?? $leave->end_date);
                        if ($minimum->gt($leave->proof_upload_deadline)) {
                            $leave->proof_upload_deadline = $minimum;
                            $leave->save();
                        }
                    }
                    if ($now->gte($leave->proof_upload_deadline) && $config->convert_to_unpaid_after_deadline) {
                        // If the scheduler never delivered a reminder, grant a full window.
                        if ($leave->leave_type === 'sick' && !$leave->last_proof_reminder_at) {
                            $leave->proof_upload_deadline = $clock->deadline($leave->end_date, $now);
                            $leave->save();
                        } else {
                            $this->convertToUnpaid($leave, $config);

                            return ['conversions' => 1];
                        }
                    }
                    $last = $leave->last_proof_reminder_at;
                    if ($last && ($leave->leave_type === 'sick'
                        ? $last->gte($slot)
                        : $last->copy()->addHours(max(1, $config->notification_frequency_hours))->gt($now))) {
                        return [];
                    }
                    $warning = $config->convert_to_unpaid_after_deadline && $this->isWarningPeriod($leave);
                    $this->sendReminderNotifications($leave, $config, $warning);
                    $leave->proof_reminder_count++;
                    $leave->last_proof_reminder_at = $now;
                    $leave->save();

                    return ['employee' => 1, 'manager' => (int) (bool) $leave->user->manager, 'warnings' => (int) $warning];
                }, 3);
            } catch (\Throwable $e) {
                report($e);
                $sent['errors'] = ($sent['errors'] ?? 0) + 1;
                continue;
            }
            foreach ($counts as $key => $count) {
                $sent[$key] += $count;
            }
        }

        return $sent;
    }

    private function dates(LeaveRequest $leave): string
    {
        return $leave->start_date->format('d M Y').' – '.$leave->end_date->format('d M Y');
    }

    /**
     * Convert a pending-proof leave to unpaid leave.
     * Reclassification and both ledger entries are atomic with the calendar update.
     */
    public function convertToUnpaid(LeaveRequest $request, LeaveConfig $config): void
    {
        DB::transaction(function () use ($request, $config) {
            $request = LeaveRequest::lockForUpdate()->findOrFail($request->id);
            if (!$request->isPendingProof() || $request->hasProof() || $request->converted_to_unpaid_at
                || !$request->proof_upload_deadline || now()->lt($request->proof_upload_deadline)
                || $config->leave_type !== $request->leave_type || !$config->convert_to_unpaid_after_deadline) {
                return;
            }
            $user = User::lockForUpdate()->findOrFail($request->user_id);
            $days = (float) ($request->partial_approved_days ?? $request->days_taken);
            $originalType = $request->original_leave_type ?? $request->leave_type;

            if ($request->leave_type === 'sick') {
                $this->settleSick($request, $user, $days);
            } else {
                $this->settleOther($request, $user, $days, $originalType);
            }

            $request->original_leave_type = $originalType;
            $request->leave_type = 'unpaid';
            $request->requires_proof = false;
            $request->status = 'converted_to_unpaid';
            $request->converted_to_unpaid_at = now();
            $request->save();

            LeaveCalendar::where('leave_request_id', $request->id)->update([
                'leave_type' => 'unpaid',
                'is_unpaid_conversion' => true,
                'is_approved' => true,
                'is_pending_proof' => false,
            ]);

            AuditService::log(
                action: 'LEAVE_CONVERTED_TO_UNPAID',
                tableName: 'leave_requests',
                recordId: $request->id,
                oldValues: ['status' => 'approved_pending_proof', 'leave_type' => $originalType],
                newValues: ['status' => $request->status, 'leave_type' => 'unpaid', 'days' => $days,
                    'deadline' => $request->proof_upload_deadline->toIso8601String()],
                logType: 'warning'
            );
            $this->notifyConversion($request, $user, $days);
        });
    }

    /**
     * Reclassify the recorded sick days only. Never debit annual leave.
     * Caller holds the request and employee locks in the same transaction.
     */
    private function settleSick(LeaveRequest $request, User $user, float $days): void
    {
        $debits = LeaveBalance::where('user_id', $user->id)
            ->where('leave_type', 'sick')->where('reference_id', $request->id)
            ->where('reference_type', 'leave_request')->lockForUpdate()->get();
        $calendar = $request->calendarEntries()->where('user_id', $user->id)
            ->where('leave_type', 'sick')->where('is_pending_proof', true)->lockForUpdate()->get();
        $recorded = $calendar->sum(fn ($row) => $row->is_half_day ? 0.5 : 1.0);
        if ($debits->count() !== 1 || $days <= 0 || $recorded != $days) {
            throw new \RuntimeException("Check sick leave ledger/calendar for request {$request->id} before settlement.");
        }
        $debit = $debits->first();
        $refund = round($debit->balance_before - $debit->balance_after, 2);
        if ($refund != 0 && $refund != $days) {
            throw new \RuntimeException("Inconsistent sick leave debit for request {$request->id}.");
        }
        $before = $user->getLeaveBalance('sick');
        if ($refund > 0) {
            $user->addLeaveBalance('sick', $refund);
        }
        $unpaid = LeaveConfig::where('leave_type', 'unpaid')->firstOrFail();
        $balance = $user->getLeaveBalance('unpaid');
        if (!$unpaid->isInfinite() && !$user->deductLeaveBalance('unpaid', $days)) {
            throw new \RuntimeException("Insufficient unpaid balance for request {$request->id}. Review required.");
        }
        foreach (['sick' => $before, 'unpaid' => $balance] as $type => $prior) {
            LeaveBalance::create([
                'user_id' => $user->id,
                'leave_type' => $type,
                'balance_before' => $prior,
                'balance_after' => $user->getLeaveBalance($type),
                'adjustment_reason' => "Missing proof by deadline. Reclassified {$days} sick days as unpaid.",
                'reference_id' => $request->id,
                'reference_type' => 'unpaid_conversion',
                'related_leave_request_id' => $request->id,
                'adjusted_at' => now(),
            ]);
        }
    }

    private function settleOther(LeaveRequest $request, User $user, float $days, string $originalType): void
    {
        $beforeRefund = $user->getLeaveBalance($originalType);
        $user->addLeaveBalance($originalType, $days);
        LeaveBalance::create([
            'user_id' => $user->id,
            'leave_type' => $originalType,
            'balance_before' => $beforeRefund,
            'balance_after' => $beforeRefund + $days,
            'adjustment_reason' => 'Refund — leave converted to unpaid (no proof)',
            'reference_id' => $request->id,
            'reference_type' => 'unpaid_conversion',
            'related_leave_request_id' => $request->id,
            'adjusted_at' => now(),
        ]);

        $unpaidConfig = LeaveConfig::where('leave_type', 'unpaid')->first();
        $isInfiniteUnpaid = $unpaidConfig && $unpaidConfig->isInfinite();

        if ($isInfiniteUnpaid) {
            LeaveBalance::create([
                'user_id' => $user->id,
                'leave_type' => 'unpaid',
                'balance_before' => $user->getLeaveBalance('unpaid'),
                'balance_after' => $user->getLeaveBalance('unpaid'),
                'adjustment_reason' => 'Unpaid leave — infinite balance (no proof uploaded)',
                'reference_id' => $request->id,
                'reference_type' => 'unpaid_conversion',
                'related_leave_request_id' => $request->id,
                'adjusted_at' => now(),
            ]);
        } else {
            $unpaidBefore = $user->getLeaveBalance('unpaid');
            $fromUnpaid = min($unpaidBefore, $days);
            if ($fromUnpaid > 0) {
                $user->deductLeaveBalance('unpaid', $fromUnpaid);
                LeaveBalance::create([
                    'user_id' => $user->id,
                    'leave_type' => 'unpaid',
                    'balance_before' => $unpaidBefore,
                    'balance_after' => $unpaidBefore - $fromUnpaid,
                    'adjustment_reason' => 'Unpaid leave deducted (no proof uploaded)',
                    'reference_id' => $request->id,
                    'reference_type' => 'unpaid_conversion',
                    'related_leave_request_id' => $request->id,
                    'adjusted_at' => now(),
                ]);
            }

            $shortfall = round($days - $fromUnpaid, 2);
            if ($shortfall > 0) {
                $annualBefore = $user->getLeaveBalance('annual');
                $deductAnnual = min($annualBefore, $shortfall);
                if ($deductAnnual > 0) {
                    $user->deductLeaveBalance('annual', $deductAnnual);
                    LeaveBalance::create([
                        'user_id' => $user->id,
                        'leave_type' => 'annual',
                        'balance_before' => $annualBefore,
                        'balance_after' => $annualBefore - $deductAnnual,
                        'adjustment_reason' => 'Fallback from unpaid (no proof uploaded)',
                        'reference_id' => $request->id,
                        'reference_type' => 'annual_fallback',
                        'is_fallback' => true,
                        'related_leave_request_id' => $request->id,
                        'adjusted_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Mark a leave request as proof uploaded and move it to awaiting manager review.
     */
    public function markProofUploaded(LeaveRequest $request, string $path, string $hash): void
    {
        DB::transaction(function () use ($request, $path, $hash) {
            $request = LeaveRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($request->isPendingProof() && !$request->hasProof(), 409, 'Proof no longer required.');
            $request->attachment_path = $path;
            $request->attachment_hash = $hash;
            $request->proof_uploaded_at = now();
            // Status remains 'approved_pending_proof' until manager reviews proof
            $request->save();

            // Notify manager for review
            $manager = $request->user->manager;
            if ($manager) {
                Notification::create([
                    'user_id' => $manager->id,
                    'type' => 'LEAVE_PROOF_UPLOADED',
                    'title' => 'Leave Proof Uploaded',
                    'message' => "{$request->user->full_name} has uploaded proof for their {$request->leave_type} leave ({$this->dates($request)}). Please review and finalize.",
                    'reference_id' => $request->id,
                    'reference_type' => LeaveRequest::class,
                ]);
            }
        });
    }

    /**
     * Manager approves the proof → status becomes 'approved' and reminders stop.
     */
    public function approveProof(LeaveRequest $request, User $approver): void
    {
        DB::transaction(function () use ($request, $approver) {
            $request = LeaveRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($request->isPendingProof() && $request->hasProof(), 409, 'No proof awaiting review.');
            $request->status = 'approved';
            $request->requires_proof = false;
            $request->proof_approved_by = $approver->id;
            $request->proof_approved_at = now();
            $request->save();

            // Update calendar
            LeaveCalendar::where('leave_request_id', $request->id)
                ->update(['is_pending_proof' => false, 'is_approved' => true]);

            Notification::create([
                'user_id' => $request->user_id,
                'type' => 'LEAVE_PROOF_APPROVED',
                'title' => 'Leave Proof Approved',
                'message' => "Your proof for {$request->leave_type} leave ({$this->dates($request)}) has been reviewed and approved.",
                'reference_id' => $request->id,
                'reference_type' => LeaveRequest::class,
            ]);
        });
    }

    // ------------------------------------------------------------
    // INTERNAL HELPERS
    // ------------------------------------------------------------

    protected function isWarningPeriod(LeaveRequest $request): bool
    {
        if (!$request->proof_upload_deadline) {
            return false;
        }
        $hoursLeft = now()->diffInHours($request->proof_upload_deadline, false);
        // Warning if < 24h to deadline OR deadline is today/tomorrow
        return $hoursLeft <= 24;
    }

    protected function sendReminderNotifications(LeaveRequest $request, LeaveConfig $config, bool $isWarning): void
    {
        $user = $request->user;
        $manager = $user->manager;
        $deadline = $request->proof_upload_deadline->copy()->timezone(LeaveProofClock::ZONE)->format('d M Y H:i').' SAST';
        $dates = $this->dates($request);
        $title = $isWarning ? 'URGENT: Leave Proof Required' : 'Reminder: Leave Proof Required';
        $message = $isWarning
            ? "Your {$request->leave_type} leave ({$dates}) will be converted to UNPAID leave by {$deadline} if proof is not uploaded."
            : "Please upload proof for your {$request->leave_type} leave ({$dates}). Deadline: {$deadline}.";

        Notification::create([
            'user_id' => $user->id,
            'type' => $isWarning ? 'LEAVE_PROOF_WARNING' : 'LEAVE_PROOF_REMINDER',
            'title' => $title,
            'action_url' => "/portal/employee/leave?request_id={$request->id}#leave-request-{$request->id}",
            'action_label' => 'Upload proof',
            'message' => $message,
            'reference_id' => $request->id,
            'reference_type' => LeaveRequest::class,
        ]);

        if ($manager) {
            Notification::create([
                'user_id' => $manager->id,
                'type' => $isWarning ? 'LEAVE_PROOF_WARNING_MANAGER' : 'LEAVE_PROOF_REMINDER_MANAGER',
                'title' => "Team Member Leave Proof — {$user->full_name}",
                'message' => "{$user->full_name}'s {$request->leave_type} leave ({$dates}) is missing proof. Deadline: {$deadline}.",
                'reference_id' => $request->id,
                'reference_type' => LeaveRequest::class,
            ]);
        }
    }

    protected function notifyConversion(LeaveRequest $request, User $user, float $days): void
    {
        Notification::create([
            'user_id' => $user->id,
            'type' => 'LEAVE_CONVERTED_TO_UNPAID',
            'title' => 'Leave Converted to Unpaid',
            'message' => "Your {$days}-day {$request->original_leave_type} leave ({$this->dates($request)}) has been converted to unpaid leave because proof was not uploaded by the deadline.",
            'reference_id' => $request->id,
            'reference_type' => LeaveRequest::class,
        ]);

        if ($user->manager) {
            Notification::create([
                'user_id' => $user->manager->id,
                'type' => 'LEAVE_CONVERTED_TO_UNPAID_MANAGER',
                'title' => 'Leave Converted to Unpaid',
                'message' => "{$user->full_name}'s {$days}-day {$request->original_leave_type} leave ({$this->dates($request)}) was converted to unpaid leave (no proof uploaded).",
                'reference_id' => $request->id,
                'reference_type' => LeaveRequest::class,
            ]);
        }
    }
}
