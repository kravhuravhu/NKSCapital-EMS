<?php

namespace App\Livewire\Employee;

use App\Services\WorkingDayService;
use App\Support\Api;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Livewire\Concerns\HasFlashMessages;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class Leave extends Component
{
    use WithFileUploads;
    use HasFlashMessages;

    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public string $tab = 'apply';
    public ?int $focusRequestId = null;

    public array $balances = [];
    public array $policies = [];
    public array $myRequests = [];
    public array $myHalfDays = [];

    public string $leaveType = 'annual';
    public string $startDate = '';
    public string $endDate = '';

    public array $reasonOptions = [];
    public string $reasonOption = '';
    public string $reasonCustom = '';
    public string $handover = '';
    public $attachment = null;
    public bool $refining = false;

    public array $conflicts = [];

    public array $selfConflicts = [];

    public ?int $proofForId = null;
    public $proofFile = null;

    public bool $showHalfDay = false;
    public array $halfDayForm = [];

    public ?int $cancelLeaveId = null;

    public function mount(): void
    {
        $requestId = request()->query('request_id');
        $this->focusRequestId = is_numeric($requestId) && (int) $requestId > 0 ? (int) $requestId : null;
        if ($this->focusRequestId) {
            $this->tab = 'requests';
        }

        $this->startDate = now()->addDay()->format('Y-m-d');
        $this->endDate = now()->addDay()->format('Y-m-d');
        $this->halfDayForm = [
            'notice_date' => now()->addDay()->format('Y-m-d'),
            'leave_time' => '14:00',
            'reason' => '',
        ];
        // load() fires via wire:init.
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        $balance = Api::get('/leave/balance');
        if ($balance['ok']) {
            $this->balances = $balance['data']['balances'] ?? [];
            $this->policies = $balance['data']['policies'] ?? [];
        }

        $this->loadReasons();
        $this->loadMyRequests();
        $this->loadMyHalfDays();

        $this->loading = false;
    }

    protected function loadReasons(): void
    {
        $response = Api::get('/leave/reasons/' . $this->leaveType);

        $options = $response['ok'] ? ($response['data'] ?? []) : [];

        if (count($options) === 0) {
            // Fallback if SQL seed was not applied: single "Other" so the form still works.
            $options = [['id' => 0, 'label' => 'Other', 'is_other' => true]];
        }

        // Several installations have both seeded and administrator-defined labels.
        $unique = [];
        foreach ($options as $option) {
            $option['label'] = Str::squish($option['label']);
            $key = Str::lower($option['label']);
            if ($key === '') {
                continue;
            }
            $unique[$key] ??= $option;
            $unique[$key]['is_other'] = $key === 'other' || !empty($unique[$key]['is_other']) || !empty($option['is_other']);
        }
        $options = array_values($unique) ?: [['id' => 0, 'label' => 'Other', 'is_other' => true]];
        $this->reasonOptions = $options;

        if (empty($this->reasonOption) || ! collect($options)->contains('label', $this->reasonOption)) {
            $this->reasonOption = $options[0]['label'] ?? '';
        }
    }

    protected function loadMyRequests(): void
    {
        $response = Api::get('/leave/history', ['per_page' => 30]);

        $this->myRequests = $response['ok']
            ? ($response['data']['data'] ?? [])
            : [];

        if ($this->focusRequestId && collect($this->myRequests)->contains('id', $this->focusRequestId)) {
            $this->dispatch('leave-request-focused', id: $this->focusRequestId);
        }
    }

    protected function loadMyHalfDays(): void
    {
        $response = Api::get('/half-day/mine');

        $this->myHalfDays = $response['ok'] ? ($response['data'] ?? []) : [];
    }

    public function updatedLeaveType(): void
    {
        $this->loadReasons();
        $this->reasonCustom = '';
    }

    public function updatedStartDate(): void
    {
        $this->checkConflicts();
    }

    public function updatedEndDate(): void
    {
        $this->checkConflicts();
    }

    protected function checkConflicts(): void
    {
        $this->conflicts = [];
        $this->selfConflicts = [];

        if ($this->dateRangeError !== null) {
            return;
        }

        $range = $this->startDate . '_' . $this->endDate;
        $response = Api::get('/leave/conflicts/' . $range);

        if ($response['ok']) {
            $this->selfConflicts = $response['data']['self_conflicts'] ?? [];
            $this->conflicts = $response['data']['team_conflicts'] ?? ($response['data']['conflicts'] ?? []);
        }
    }

    public function getIsOtherReasonProperty(): bool
    {
        $selected = collect($this->reasonOptions)->firstWhere('label', $this->reasonOption);

        return (bool) ($selected['is_other'] ?? false);
    }

    public function getAttachmentRequiredProperty(): bool
    {
        if ($this->leaveType === 'sick') {
            return false;
        }
        $policy = collect($this->policies)->firstWhere('leave_type', $this->leaveType);
        return !empty($policy['requires_attachment'])
            && $this->daysTaken >= (float) ($policy['min_days_attachment'] ?? 0);
    }

    public function getDateRangeErrorProperty(): ?string
    {
        $validator = Validator::make([
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
        ], [
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d',
        ], [
            'start_date.required' => 'Choose a start date.',
            'end_date.required' => 'Choose an end date.',
            'start_date.date_format' => 'Choose a valid start date.',
            'end_date.date_format' => 'Choose a valid end date.',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        return $this->endDate < $this->startDate
            ? 'The end date must be on or after the start date.'
            : null;
    }

    public function getDaysTakenProperty(): float
    {
        if ($this->dateRangeError !== null) return 0;

        $start = Carbon::parse($this->startDate);
        $end = Carbon::parse($this->endDate);

        // No weekends, no public holidays
        return (float) app(WorkingDayService::class)->workingDaysBetween($start, $end);
    }

    /** Public holidays inside the chosen dates, shown so the day count is no surprise. */
    public function getHolidaysInRangeProperty(): array
    {
        if ($this->dateRangeError !== null) return [];

        $start = Carbon::parse($this->startDate);
        $end = Carbon::parse($this->endDate);

        return app(WorkingDayService::class)->weekdayHolidaysBetween($start, $end);
    }

    public function getLeaveTypesProperty(): array
    {
        return collect($this->balances)
            ->keys()
            ->mapWithKeys(fn ($key) => [$key => ucfirst($key) . ' Leave'])
            ->toArray();
    }

        public function getPendingRequestsProperty(): array
    {
        return array_values(array_filter(
            $this->myRequests,
            fn ($r) => in_array($r['status'] ?? '', ['pending', 'hold', 'approved_pending_proof'], true)
        ));
    }

    public function getHalfDayBannerProperty(): ?array
    {
        foreach ($this->myHalfDays as $notice) {
            $status = $notice['status'] ?? '';

            if ($status === 'pending') {
                return $notice;
            }

            if ($status === 'acknowledged'
                && isset($notice['notice_date'])
                && \Carbon\Carbon::parse($notice['notice_date'])->isToday()) {
                return $notice;
            }
        }

        return null;
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['apply', 'pending', 'requests', 'half-day'], true)) {
            $this->tab = $tab;
            $this->error = null;

            if (in_array($tab, ['pending', 'requests'], true)) $this->loadMyRequests();
            if ($tab === 'half-day') $this->loadMyHalfDays();
        }
    }

    public function refineReason(): void
    {
        if (strlen(trim($this->reasonCustom)) < 3) {
            $this->error = 'Type a rough reason first, then click Refine.';
            return;
        }

        $this->refining = true;
        $response = Api::post('/ai/refine-leave-reason', [
            'rough_reason' => $this->reasonCustom,
            'leave_type' => $this->leaveType,
        ]);

        if ($response['ok']) {
            $this->reasonCustom = $response['data']['text'] ?? $this->reasonCustom;
            $this->flash = 'Reason refined.';
        } else {
            $this->error = $response['message'] ?? 'AI is unavailable right now.';
        }

        $this->refining = false;
    }

    public function resetForm(): void
    {
        $this->leaveType = 'annual';
        $this->startDate = now()->addDay()->format('Y-m-d');
        $this->endDate = now()->addDay()->format('Y-m-d');
        $this->reasonCustom = '';
        $this->handover = '';
        $this->attachment = null;
        $this->flash = null;
        $this->error = null;
        $this->conflicts = [];
        $this->selfConflicts = [];
        $this->loadReasons();
    }

    public function submit(): void
    {
        $this->error = null;
        $this->flash = null;

        if (($dateError = $this->dateRangeError) !== null) {
            $this->error = $dateError;
            return;
        }

        if (empty($this->reasonOption)) {
            $this->error = 'Select a reason for leave.';
            return;
        }

        if ($this->isOtherReason && strlen(trim($this->reasonCustom)) < 3) {
            $this->error = 'Describe the reason (at least 3 characters).';
            return;
        }

        if ($this->daysTaken <= 0) {
            $this->error = 'No working days in the selected range.';
            return;
        }

        if (! empty($this->selfConflicts)) {
            $this->error = 'You already have leave on some of these dates. Pick different dates.';
            return;
        }

        $reason = $this->isOtherReason ? $this->reasonCustom : $this->reasonOption;

        if (! empty($this->handover)) {
            $reason .= "\n\nHandover: " . $this->handover;
        }

        $payload = [
            'leave_type' => $this->leaveType,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'reason' => $reason,
        ];

        $response = $this->attachment
            ? Api::upload('/leave/apply', $payload, ['attachment' => $this->attachment])
            : Api::post('/leave/apply', $payload);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to submit the leave request.');
            return;
        }

        $data = $response['data'] ?? [];
        $days = (float) ($data['days_taken'] ?? $this->daysTaken);
        $autoApproved = (bool) ($data['auto_approved'] ?? false);
        $noApprover = ! ($data['awaiting_approver'] ?? true);
        $needsProof = (bool) ($data['requires_proof'] ?? false) && !$this->attachment;
        $earlyProof = $this->leaveType === 'sick' && $days > 2 && $this->attachment;
        $shortSick = $this->leaveType === 'sick' && $autoApproved;

        $this->resetForm();
        $this->load();

        $this->flash = $autoApproved
            ? "Leave approved automatically. {$days} " . Str::plural('day', $days) . ' will show on your timesheet.'
            : 'Leave request submitted. Your manager has been notified.' . ($needsProof ? ' You will need to upload proof once it is approved.' : '');

        if ($earlyProof) {
            $this->flash = 'Sick leave submitted with proof for manager review.';
        } elseif ($shortSick) {
            $this->flash = 'Sick leave approved automatically. Your manager can acknowledge the notice.';
        }

        if ($noApprover) {
            $this->error = 'No manager is assigned to you, so nobody has been notified. Ask an administrator to assign one.';
        }

        $this->tab = $autoApproved ? 'requests' : 'pending';
    }

    /** Same rule as the API: cancellable status and at least 2 days before the start. */
    public function canCancelRow(array $row): bool
    {
        return in_array($row['status'] ?? '', ['pending', 'hold', 'approved', 'auto_approved', 'partially_approved', 'approved_pending_proof'], true)
            && Carbon::today()->diffInDays(Carbon::parse($row['start_date'])->startOfDay(), false) >= 2;
    }

    public function cancelRequest(int $id): void
    {
        $this->error = null;
        $this->flash = null;

        $response = Api::post('/leave/cancel', ['leave_request_id' => $id]);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to cancel the leave request.');
            return;
        }

        $returned = (float) ($response['data']['days_returned'] ?? 0);

        $this->load();
        $this->flash = 'Leave request cancelled.' . ($returned > 0 ? " {$returned} " . Str::plural('day', $returned) . ' returned to your balance.' : '');
    }

    public function openProof(int $id): void
    {
        $this->proofForId = $id;
        $this->proofFile = null;
        $this->error = null;
    }

    public function closeProof(): void
    {
        $this->proofForId = null;
        $this->proofFile = null;
    }

    public function uploadProof(): void
    {
        $this->error = null;

        if (! $this->proofForId || ! $this->proofFile) {
            $this->error = 'Choose a PDF, image or zip file first.';
            return;
        }

        $response = Api::upload("/leave/{$this->proofForId}/upload-attachment", [], ['attachment' => $this->proofFile]);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to upload the proof.');
            return;
        }

        $this->closeProof();
        $this->load();
        $this->flash = 'Proof uploaded. Your manager will review it.';
    }

    protected function failWith(array $response, string $fallback): void
    {
        $message = $response['message'] ?? null;
        $first = collect($response['errors'] ?? [])->flatten()->first();

        // Rule failures carry a readable message; validation failures carry field errors
        $this->error = ($message && $message !== 'Validation failed')
            ? $message
            : (is_string($first) && $first !== '' ? $first : ($message ?: $fallback));
    }

    public static function requestStatus(array $row): string
    {
        if ($row['status'] === 'approved_pending_proof') {
            return empty($row['proof_uploaded_at']) ? 'Pre-approved · proof due' : 'Proof uploaded · awaiting review';
        }
        if ($row['status'] === 'approved' && !empty($row['proof_approved_at'])) {
            return 'Approved and reviewed';
        }
        if ($row['status'] === 'auto_approved' && !empty($row['acknowledgement_due_at'])) {
            return empty($row['acknowledged_at']) ? 'Auto-approved · awaiting acknowledgement' : 'Auto-approved · acknowledged';
        }
        return ucfirst(str_replace('_', ' ', $row['status']));
    }

    public static function statusTone(string $status): string
    {
        return match ($status) {
            'approved', 'auto_approved' => 'success',
            'rejected', 'cancelled' => 'danger',
            default => 'gold',
        };
    }

    public function openHalfDay(): void
    {
        $this->halfDayForm = [
            'notice_date' => now()->addDay()->format('Y-m-d'),
            'leave_time' => '14:00',
            'reason' => '',
        ];
        $this->showHalfDay = true;
    }

    public function closeHalfDay(): void
    {
        $this->showHalfDay = false;
    }

    public function submitHalfDay(): void
    {
        $this->error = null;

        $response = Api::post('/half-day/request', $this->halfDayForm);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to send the half-day notice.');
            return;
        }

        $this->flash = 'Half-day notice sent to your manager.';
        $this->closeHalfDay();
        $this->loadMyHalfDays();
    }

    public function openCancelModal(int $id): void
    {
        $this->error = null;
        $this->cancelLeaveId = $id;
    }

    public function closeCancelModal(): void
    {
        $this->cancelLeaveId = null;
    }

    public function confirmCancelRequest(): void
    {
        if (! $this->cancelLeaveId) {
            return;
        }

        $id = $this->cancelLeaveId;
        $this->closeCancelModal();
        $this->cancelRequest($id);
    }

    public function render()
    {
        return view('livewire.employee.leave')
            ->layout('layouts.portal', ['title' => 'Leave', 'breadcrumb' => 'Leave']);
    }
}
