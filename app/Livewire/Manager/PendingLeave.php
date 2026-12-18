<?php

namespace App\Livewire\Manager;

use App\Support\Api;
use Livewire\Component;
use App\Livewire\Concerns\HasFlashMessages;

class PendingLeave extends Component
{
    use HasFlashMessages;
    
    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public array $requests = [];

    /** 'decisions' = pending and held requests, 'proof' = uploaded proof awaiting review */
    public string $mode = 'decisions';
    public array $pagination = [];
    public array $configs = [];
    public int $page = 1;

    public bool $showView = false;
    public ?array $viewData = null;

    public bool $showReject = false;
    public ?int $rejectId = null;
    public string $rejectReason = '';

    public bool $showPartial = false;
    public ?int $partialId = null;
    public int $partialMax = 0;
    public string $partialDays = '';
    public string $partialComment = '';

    public ?int $holdId = null;
    public string $holdReason = '';

    public bool $showApprove = false;
    public ?int $approveId = null;
    public string $approveComment = '';

    public ?int $approveProofId = null;

    public function mount(): void
    {
        // initPage() fires from wire:init.
    }

    public function initPage(): void
    {
        $this->loadConfigs();
        $this->load();
    }

    // load leave config once so we can gate the partial button
    protected function loadConfigs(): void
    {
        $response = Api::get('/admin/leave-config');

        if (!$response['ok']) {
            return;
        }

        $rows = $response['data'] ?? [];

        $this->configs = collect($rows)
            ->keyBy('leave_type')
            ->toArray();
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        $response = Api::get('/leave/pending', array_filter([
            'page' => $this->page,
            'per_page' => 15,
            'scope' => $this->mode === 'proof' ? 'proof' : null,
        ]));

        if (!$response['ok']) {
            $this->error = $response['message'] ?? 'Unable to load pending leave requests.';
            $this->loading = false;
            return;
        }

        $paginator = $response['data'] ?? [];

        $this->requests = $paginator['data'] ?? [];
        $this->pagination = [
            'current_page' => $paginator['current_page'] ?? 1,
            'last_page'    => $paginator['last_page'] ?? 1,
            'total'        => $paginator['total'] ?? 0,
        ];

        $this->loading = false;
    }

    public function switchMode(string $mode): void
    {
        if (! in_array($mode, ['decisions', 'proof'], true)) return;

        $this->mode = $mode;
        $this->page = 1;
        $this->error = null;
        $this->flash = null;
        $this->load();
    }

    public function acknowledge(int $id): void
    {
        $this->error = $this->flash = null;
        $response = Api::post("/leave/{$id}/acknowledge");
        if (!$response['ok']) {
            $this->failWith($response, 'Unable to acknowledge sick leave.');
            return;
        }
        $this->load();
        $this->flash = 'Sick leave acknowledged. Reminders stopped.';
    }

    public function approvalLabel(array $row): string
    {
        if (($row['leave_type'] ?? '') !== 'sick' || (float) ($row['days_taken'] ?? 0) <= 2) {
            return 'Approve';
        }
        return empty($row['attachment_path']) ? 'Pre-approve' : 'Accept proof and approve';
    }

    public function approveProof(int $id): void
    {
        $this->error = null;
        $this->flash = null;

        $response = Api::post("/leave/{$id}/approve-proof");

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to approve the proof.');
            return;
        }

        $this->load();
        $this->flash = 'Proof approved. The leave is now fully approved and the employee has been notified.';
    }

    public function gotoPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->load();
    }

    // partial only when threshold is set and the request exceeds it
    public function canPartial(array $row): bool
    {
        $type = $row['leave_type'] ?? null;

        if (!$type || $type === 'sick' || !isset($this->configs[$type])) {
            return false;
        }

        $cfg = $this->configs[$type];
        $threshold = (int) ($cfg['partial_approve_threshold'] ?? 0);

        if ($threshold <= 0) {
            return false;
        }

        return (float) ($row['days_taken'] ?? 0) > $threshold;
    }

    // flag for the row so the manager can see why partial is available
    public function requiresProofAfter(array $row): bool
    {
        $type = $row['leave_type'] ?? null;

        if ($type === 'sick') {
            return $this->approvalLabel($row) === 'Pre-approve';
        }
        if (!$type || !isset($this->configs[$type])) {
            return false;
        }

        $cfg = $this->configs[$type];
        $after = (int) ($cfg['requires_proof_after'] ?? 0);

        if ($after <= 0) {
            return false;
        }

        return (float) ($row['days_taken'] ?? 0) > $after;
    }

    public function view(int $id): void
    {
        $this->error = null;

        $row = collect($this->requests)->firstWhere('id', $id);

        if (!$row) {
            $this->error = 'Leave request not found.';
            return;
        }

        $this->viewData = $row;
        $this->showView = true;
    }

    public function closeView(): void
    {
        $this->showView = false;
        $this->viewData = null;
    }

    public function approve(int $id): void
    {
        $this->openApprove($id);
    }

    public function hold(int $id): void
    {
        $this->error = null;
        $this->flash = null;

        $row = collect($this->requests)->firstWhere('id', $id);
        $reason = trim($this->holdReason);

        if ($reason === '') {
            $this->error = 'Add a reason so the employee knows what is needed.';
            return;
        }

        $response = Api::post('/leave/hold', ['leave_request_id' => $id, 'reason' => $reason]);

        if (! $response['ok']) {
            $this->failWith($response, 'Failed to place the request on hold.');
            return;
        }

        $this->closeHold();
        $this->closeView();
        $this->load();
        $this->flash = 'Leave request placed on hold. The employee has been notified.';
    }

    public function openHold(int $id): void
    {
        $this->holdId = $id;
        $this->holdReason = '';
        $this->error = null;
    }

    public function closeHold(): void
    {
        $this->holdId = null;
        $this->holdReason = '';
    }

    protected function failWith(array $response, string $fallback): void
    {
        $message = $response['message'] ?? null;
        $first = collect($response['errors'] ?? [])->flatten()->first();

        $this->error = ($message && $message !== 'Validation failed')
            ? $message
            : (is_string($first) && $first !== '' ? $first : ($message ?: $fallback));
    }

    public function openReject(int $id): void
    {
        $this->rejectId = $id;
        $this->rejectReason = '';
        $this->showReject = true;
    }

    public function closeReject(): void
    {
        $this->showReject = false;
        $this->rejectId = null;
        $this->rejectReason = '';
    }

    public function submitReject(): void
    {
        $this->error = null;

        if (!$this->rejectReason) {
            $this->error = 'Please provide a rejection reason.';
            return;
        }

        $response = Api::post('/leave/reject', [
            'leave_request_id' => $this->rejectId,
            'reason' => $this->rejectReason,
        ]);

        if (!$response['ok']) {
            $this->failWith($response, 'Failed to reject leave request.');
            return;
        }

        $this->closeReject();
        $this->closeView();
        $this->load();
        $this->flash = 'Leave request rejected. The employee has been notified.';
    }

    public function openPartial(int $id): void
    {
        $row = collect($this->requests)->firstWhere('id', $id);

        if (!$row) {
            $this->error = 'Leave request not found.';
            return;
        }

        if (!$this->canPartial($row)) {
            $this->error = 'Partial approval is not available for this request.';
            return;
        }

        $this->partialId = $id;
        $this->partialMax = (int) floor((float) ($row['days_taken'] ?? 0));
        $this->partialDays = (string) max(1, $this->partialMax - 1);
        $this->partialComment = '';
        $this->showPartial = true;
    }

    public function closePartial(): void
    {
        $this->showPartial = false;
        $this->partialId = null;
        $this->partialDays = '';
        $this->partialComment = '';
    }

    public function submitPartial(): void
    {
        $this->error = null;

        $days = (float) $this->partialDays;

        if ($days < 0.5) {
            $this->error = 'Approved days must be at least 0.5.';
            return;
        }

        if ($days >= $this->partialMax) {
            $this->error = 'Approved days must be less than the requested total. Use Approve for a full approval.';
            return;
        }

        $response = Api::post('/leave/partial-approve', [
            'leave_request_id' => $this->partialId,
            'approved_days' => $days,
            'comment' => $this->partialComment ?: null,
        ]);

        if (!$response['ok']) {
            $this->failWith($response, 'Failed to partially approve leave request.');
            return;
        }

        $this->closePartial();
        $this->closeView();
        $this->load();
        $this->flash = 'Leave request partially approved. The employee has been notified.';
    }

    public static function leaveIcon(string $type): string
    {
        return match ($type) {
            'annual'    => 'fa-solid fa-umbrella-beach',
            'sick'      => 'fa-solid fa-thermometer-half',
            'family'    => 'fa-solid fa-users',
            'unpaid'    => 'fa-solid fa-coins',
            'study'     => 'fa-solid fa-graduation-cap',
            'maternity' => 'fa-solid fa-baby',
            'paternity' => 'fa-solid fa-person-breastfeeding',
            default     => 'fa-solid fa-calendar',
        };
    }

    public static function statusTone(string $status): string
    {
        return match ($status) {
            'pending' => 'gold',
            'hold'    => 'blue',
            default   => 'muted',
        };
    }

    public function openApprove(int $id): void
    {
        $this->approveId = $id;
        $this->approveComment = '';
        $this->error = null;
        $this->showApprove = true;
    }

    public function closeApprove(): void
    {
        $this->showApprove = false;
        $this->approveId = null;
        $this->approveComment = '';
    }

    public function submitApprove(): void
    {
        $this->error = null;
        $this->flash = null;

        $response = Api::post('/leave/approve', [
            'leave_request_id' => $this->approveId,
            'comment' => $this->approveComment ?: null,
        ]);

        if (! $response['ok']) {
            $this->failWith($response, 'Failed to approve leave request.');
            return;
        }

        $this->closeApprove();
        $this->flash = ($response['data']['requires_proof'] ?? false)
            ? 'Leave pre-approved. The employee can upload proof on return.'
            : 'Leave approved. The employee has been notified.';
        $this->closeView();
        $this->load();
    }

    public function openApproveProof(int $id): void
    {
        $this->error = null;
        $this->approveProofId = $id;
    }

    public function closeApproveProof(): void
    {
        $this->approveProofId = null;
    }

    public function confirmApproveProof(): void
    {
        if (! $this->approveProofId) {
            return;
        }

        $id = $this->approveProofId;
        $this->closeApproveProof();
        $this->approveProof($id);
    }

    public function render()
    {
        return view('livewire.manager.pending-leave')
            ->layout('layouts.portal', ['title' => 'Pending Leave', 'breadcrumb' => 'Leave Requests']);
    }
}