<div class="page-pending-leave" wire:init="initPage">
    <x-nks.loading-overlay :loading="$loading" targets="initPage" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    @if ($loading)
        <x-nks.spinner block label="Loading pending leave requests…" />
    @else
        <div class="panel pl-panel">
            <div class="pl-header">
                <i class="fa-solid fa-umbrella-beach pl-header-icon"></i>
                <div>
                    <h2>{{ $mode === 'proof' ? 'Proof Awaiting Review' : 'Pending Leave Requests' }}</h2>
                    <p>{{ $mode === 'proof' ? 'Supporting documents your team uploaded for approved leave' : 'Leave requests from your team awaiting your decision' }}</p>
                </div>
            </div>

            <div class="pl-tabs" style="display: flex; gap: 8px; margin: 0 0 16px;">
                <button type="button" wire:click="switchMode('decisions')"
                        class="nks-btn nks-btn--sm {{ $mode === 'decisions' ? 'nks-btn--primary' : 'nks-btn--outline' }}">
                    Decisions
                </button>
                <button type="button" wire:click="switchMode('proof')"
                        class="nks-btn nks-btn--sm {{ $mode === 'proof' ? 'nks-btn--primary' : 'nks-btn--outline' }}">
                    Proof review
                </button>
            </div>

            @if (count($requests) === 0)
                <div class="pl-empty">
                    <i class="fa-solid fa-calendar-check"></i>
                    <strong>{{ $mode === 'proof' ? 'No proof to review' : 'No pending leave requests' }}</strong>
                    <span>{{ $mode === 'proof' ? 'When your team uploads proof for approved leave, it will appear here.' : 'When your team members request leave, it will appear here for review.' }}</span>
                </div>
            @else
                <div class="pl-table-wrapper">
                    <table class="pl-table">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Leave Type</th>
                                <th>Dates</th>
                                <th>Days</th>
                                <th>Status</th>
                                <th>Reason</th>
                                <th style="width: 220px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $row)
                                <tr wire:key="pl-{{ $row['id'] }}">
                                    <td>
                                        <div class="pl-employee">
                                            <div class="pl-employee-avatar">
                                                <i class="fa-solid fa-user"></i>
                                            </div>
                                            <div>
                                                <div class="pl-employee-name">
                                                    {{ $row['user']['first_name'] ?? '' }} {{ $row['user']['last_name'] ?? '' }}
                                                </div>
                                                <div class="pl-employee-meta">
                                                    {{ $row['user']['employee_number'] ?? '' }}
                                                    @if (!empty($row['user']['department']))
                                                        · {{ $row['user']['department'] }}
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="pl-type">
                                            <i class="{{ \App\Livewire\Manager\PendingLeave::leaveIcon($row['leave_type'] ?? '') }}"></i>
                                            <span>{{ ucfirst($row['leave_type'] ?? '—') }}</span>
                                            @if ($this->requiresProofAfter($row))
                                                <span class="pl-proof-hint" title="Proof upload required after approval">
                                                    <i class="fa-solid fa-paperclip"></i>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        {{ \Carbon\Carbon::parse($row['start_date'])->format('d M Y') }}
                                        <span class="pl-date-sep">→</span>
                                        {{ \Carbon\Carbon::parse($row['end_date'])->format('d M Y') }}
                                    </td>
                                    <td class="pl-days">{{ (float) ($row['days_taken'] ?? 0) }}</td>
                                    <td>
                                        <x-nks.badge :tone="\App\Livewire\Manager\PendingLeave::statusTone($row['status'] ?? 'pending')">
                                            {{ ucfirst(str_replace('_', ' ', $row['status'] ?? 'pending')) }}
                                        </x-nks.badge>
                                    </td>
                                    <td>
                                        <span class="pl-reason">{{ \Illuminate\Support\Str::limit($row['reason'] ?? '—', 60) }}</span>
                                        @if (($row['status'] ?? '') === 'hold' && ! empty($row['rejection_reason']))
                                            <small>On hold: {{ $row['rejection_reason'] }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if (($row['status'] ?? '') === 'auto_approved')
                                            <button type="button" class="nks-btn nks-btn--primary nks-btn--sm"
                                                    wire:click="acknowledge({{ $row['id'] }})" wire:loading.attr="disabled">
                                                Acknowledge
                                            </button>
                                        @elseif ($mode === 'proof')
                                            <div class="pl-actions">
                                                <a href="/portal/leave/{{ $row['id'] }}/attachment" target="_blank"
                                                   class="nks-btn nks-btn--outline nks-btn--sm">
                                                    <i class="fa-solid fa-file-arrow-down"></i>
                                                    View proof
                                                </a>
                                                <button type="button" wire:click="openApproveProof({{ $row['id'] }})"
                                                        class="nks-btn nks-btn--primary nks-btn--sm">
                                                    <i class="fa-solid fa-check"></i>
                                                    Accept
                                                </button>
                                            </div>
                                        @else
                                            <div class="pl-actions">
                                            <button type="button"
                                                    wire:click="view({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--outline nks-btn--sm">
                                                <i class="fa-solid fa-eye"></i>
                                                View
                                            </button>
                                            <button type="button"
                                                    wire:click="approve({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--primary nks-btn--sm">
                                                <i class="fa-solid fa-check"></i>
                                                {{ $this->approvalLabel($row) }}
                                            </button>
                                            @if (($row['status'] ?? '') === 'pending')
                                                <button type="button"
                                                        wire:click="openHold({{ $row['id'] }})"
                                                        class="nks-btn nks-btn--outline nks-btn--sm">
                                                    <i class="fa-solid fa-pause"></i>
                                                    Hold
                                                </button>
                                            @endif
                                            @if ($this->canPartial($row))
                                                <button type="button"
                                                        wire:click="openPartial({{ $row['id'] }})"
                                                        class="nks-btn nks-btn--outline nks-btn--sm">
                                                    <i class="fa-solid fa-scissors"></i>
                                                    Partial
                                                </button>
                                            @endif
                                            <button type="button"
                                                    wire:click="openReject({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--danger nks-btn--sm">
                                                <i class="fa-solid fa-xmark"></i>
                                                Reject
                                            </button>
                                        </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if (($pagination['last_page'] ?? 1) > 1)
                    <div class="pl-pagination">
                        <button type="button"
                                wire:click="gotoPage({{ max(1, $pagination['current_page'] - 1) }})"
                                class="nks-btn nks-btn--outline nks-btn--sm"
                                @if ($pagination['current_page'] <= 1) disabled @endif>
                            <i class="fa-solid fa-chevron-left"></i>
                            Previous
                        </button>
                        <span class="pl-page-info">
                            Page {{ $pagination['current_page'] }} of {{ $pagination['last_page'] }}
                            ({{ $pagination['total'] }} total)
                        </span>
                        <button type="button"
                                wire:click="gotoPage({{ min($pagination['last_page'], $pagination['current_page'] + 1) }})"
                                class="nks-btn nks-btn--outline nks-btn--sm"
                                @if ($pagination['current_page'] >= $pagination['last_page']) disabled @endif>
                            Next
                            <i class="fa-solid fa-chevron-right"></i>
                        </button>
                    </div>
                @endif
            @endif
        </div>
    @endif

    @if ($showView && $viewData)
        <div class="pl-modal-backdrop" wire:click.self="closeView">
            <div class="pl-modal pl-modal--lg">
                <header class="pl-modal-head">
                    <h3>Leave Request Details</h3>
                    <button type="button" wire:click="closeView" class="pl-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="pl-modal-body">
                    <div class="pl-detail-meta">
                        <div>
                            <span class="pl-detail-label">Employee</span>
                            <span class="pl-detail-value">
                                {{ $viewData['user']['first_name'] ?? '' }} {{ $viewData['user']['last_name'] ?? '' }}
                            </span>
                        </div>
                        <div>
                            <span class="pl-detail-label">Leave Type</span>
                            <span class="pl-detail-value">
                                {{ ucfirst($viewData['leave_type'] ?? '—') }}
                            </span>
                        </div>
                        <div>
                            <span class="pl-detail-label">Dates</span>
                            <span class="pl-detail-value">
                                {{ \Carbon\Carbon::parse($viewData['start_date'])->format('d M Y') }}
                                →
                                {{ \Carbon\Carbon::parse($viewData['end_date'])->format('d M Y') }}
                            </span>
                        </div>
                        <div>
                            <span class="pl-detail-label">Days</span>
                            <span class="pl-detail-value">{{ (float) ($viewData['days_taken'] ?? 0) }}</span>
                        </div>
                    </div>

                    <div class="pl-detail-section">
                        <span class="pl-detail-label">Reason</span>
                        <p class="pl-detail-text">{{ $viewData['reason'] ?? '—' }}</p>
                    </div>

                    @if (!empty($viewData['attachment_path']))
                        <div class="pl-detail-section">
                            <span class="pl-detail-label">Attachment</span>
                            <a href="/portal/leave/{{ $viewData['id'] }}/attachment"
                               target="_blank"
                               class="nks-btn nks-btn--outline nks-btn--sm">
                                <i class="fa-solid fa-paperclip"></i>
                                View Attachment
                            </a>
                        </div>
                    @endif
                </div>
                <footer class="pl-modal-foot">
                    <button type="button" wire:click="closeView" class="nks-btn nks-btn--outline">
                        Close
                    </button>
                    <button type="button"
                            wire:click="approve({{ $viewData['id'] }})"
                            class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-check"></i>
                        {{ $this->approvalLabel($viewData) }}
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showReject)
        <div class="pl-modal-backdrop" wire:click.self="closeReject">
            <div class="pl-modal">
                <header class="pl-modal-head">
                    <h3>Reject Leave Request</h3>
                    <button type="button" wire:click="closeReject" class="pl-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="pl-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">
                            Reason <span class="nks-required">*</span>
                        </label>
                        <textarea wire:model="rejectReason"
                                  class="nks-textarea"
                                  placeholder="Explain why this request is being rejected."></textarea>
                    </div>
                </div>
                <footer class="pl-modal-foot">
                    <button type="button" wire:click="closeReject" class="nks-btn nks-btn--outline">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitReject" class="nks-btn nks-btn--danger">
                        <i class="fa-solid fa-xmark"></i>
                        Confirm Rejection
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showApprove)
        <div class="pl-modal-backdrop" wire:click.self="closeApprove">
            <div class="pl-modal">
                <header class="pl-modal-head">
                    @php($decision = collect($requests)->firstWhere('id', $approveId) ?? [])
                    <h3>{{ $this->approvalLabel($decision) }} leave request</h3>
                    <button type="button" wire:click="closeApprove" class="pl-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="pl-modal-body">
                    <div class="nks-field">
                        @if (!empty($decision['attachment_path']))
                            <a href="/portal/leave/{{ $approveId }}/attachment" target="_blank" rel="noopener">Review supporting document</a>
                        @elseif ($this->approvalLabel($decision) === 'Pre-approve')
                            <p>Proof will be due after the employee returns to work.</p>
                        @endif
                        <label class="nks-label">Comment (optional)</label>
                        <textarea wire:model="approveComment"
                                  class="nks-textarea"
                                  placeholder="Any note for the employee."></textarea>
                    </div>
                </div>
                <footer class="pl-modal-foot">
                    <button type="button" wire:click="closeApprove" class="nks-btn nks-btn--outline">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitApprove"
                            wire:loading.attr="disabled" wire:target="submitApprove"
                            class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="submitApprove"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitApprove"></span>
                        {{ $this->approvalLabel($decision) }}
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showPartial)
        <div class="pl-modal-backdrop" wire:click.self="closePartial">
            <div class="pl-modal">
                <header class="pl-modal-head">
                    <h3>Partially Approve Leave</h3>
                    <button type="button" wire:click="closePartial" class="pl-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="pl-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">
                            Approved Days <span class="nks-required">*</span>
                        </label>
                        <input type="number"
                               wire:model="partialDays"
                               min="0.5"
                               max="{{ $partialMax - 1 }}"
                               step="0.5"
                               class="nks-input">
                        <span class="nks-help">Max {{ $partialMax }} — use Approve for the full request.</span>
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Comment (optional)</label>
                        <textarea wire:model="partialComment"
                                  class="nks-textarea"
                                  placeholder="Explain the partial approval."></textarea>
                    </div>
                </div>
                <footer class="pl-modal-foot">
                    <button type="button" wire:click="closePartial" class="nks-btn nks-btn--outline">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitPartial" class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-scissors"></i>
                        Confirm Partial
                    </button>
                </footer>
            </div>
        </div>
    @endif
    @if ($holdId)
        <div class="pl-modal-backdrop" wire:click.self="closeHold">
            <div class="pl-modal">
                <header class="pl-modal-head">
                    <h3>Place Request On Hold</h3>
                    <button type="button" wire:click="closeHold" class="pl-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="pl-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">Reason <span class="nks-required">*</span></label>
                        <textarea wire:model="holdReason" class="nks-textarea"
                                  placeholder="What do you need from the employee before deciding?"></textarea>
                    </div>
                </div>
                <footer class="pl-modal-foot">
                    <button type="button" wire:click="closeHold" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="hold({{ $holdId }})"
                            wire:loading.attr="disabled" wire:target="hold"
                            class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-pause" wire:loading.remove wire:target="hold"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="hold"></span>
                        Place on hold
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>

@if ($approveProofId)
    <div class="pl-modal-backdrop" wire:click.self="closeApproveProof" @keydown.escape.window="$wire.closeApproveProof()">
        <div class="pl-modal">
            <header class="pl-modal-head">
                <h3>Accept this proof?</h3>
                <button type="button" wire:click="closeApproveProof" class="pl-modal-close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </header>
            <div class="pl-modal-body">
                <p style="font-size: 13px; line-height: 1.55;">
                    Accepting the proof will fully approve the leave request.
                    The employee will be notified and the days will appear on their timesheet.
                </p>
            </div>
            <footer class="pl-modal-foot">
                <button type="button" wire:click="closeApproveProof" class="nks-btn nks-btn--outline">
                    Cancel
                </button>
                <button type="button" wire:click="confirmApproveProof"
                        wire:loading.attr="disabled" wire:target="confirmApproveProof"
                        class="nks-btn nks-btn--primary">
                    <i class="fa-solid fa-check" wire:loading.remove wire:target="confirmApproveProof"></i>
                    <span class="nks-btn-spinner" wire:loading wire:target="confirmApproveProof"></span>
                    Yes, accept proof
                </button>
            </footer>
        </div>
    </div>
@endif