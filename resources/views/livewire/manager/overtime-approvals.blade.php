<div class="page-overtime-approvals" wire:init="load">
    <x-nks.loading-overlay :loading="$loading" targets="load" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    <div class="oa-stats">
        <div class="oa-stat oa-stat--gold">
            <div class="oa-stat-head"><i class="fa-solid fa-hourglass-half"></i><span>Pending Requests</span></div>
            <div class="oa-stat-value">{{ $this->stats['pending'] }}</div>
        </div>
        <div class="oa-stat oa-stat--success">
            <div class="oa-stat-head"><i class="fa-solid fa-circle-check"></i><span>Approved Caps</span></div>
            <div class="oa-stat-value">{{ $this->stats['approved'] }}</div>
        </div>
        <div class="oa-stat oa-stat--purple">
            <div class="oa-stat-head"><i class="fa-solid fa-business-time"></i><span>Approved Overtime</span></div>
            <div class="oa-stat-value">{{ number_format($this->stats['ot_hours'], 1) }}h</div>
        </div>
        <div class="oa-stat oa-stat--blue">
            <div class="oa-stat-head"><i class="fa-solid fa-calendar-week"></i><span>Weekend / Holiday</span></div>
            <div class="oa-stat-value">{{ number_format($this->stats['wh_hours'], 1) }}h</div>
        </div>
    </div>

    <div class="panel oa-panel">
        <div class="oa-header">
            <i class="fa-solid fa-business-time oa-header-icon"></i>
            <div>
                <h2>Overtime &amp; Hour Caps</h2>
                <p>Approve weekday overtime and weekend or public holiday work by date.</p>
            </div>
            <div class="oa-header-actions">
                <input type="month" wire:model.live="month" class="oa-month-input">
                <button type="button" wire:click="openGrant" class="nks-btn nks-btn--primary nks-btn--sm">
                    <i class="fa-solid fa-plus"></i>
                    Pre-Approve / Set Cap
                </button>
            </div>
        </div>

        <nav class="nks-tabs oa-tabs">
            @foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Declined', 'revoked' => 'Revoked'] as $key => $label)
                <button type="button"
                        wire:click="selectStatus('{{ $key }}')"
                        class="nks-tab {{ $statusFilter === $key ? 'is-active' : '' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        @if ($loading)
            <x-nks.spinner block label="Loading overtime requests..." />
        @elseif (count($rows) === 0)
            <div class="oa-empty">
                <i class="fa-solid fa-business-time"></i>
                <strong>No overtime requests or caps</strong>
                <span>When team members request overtime or weekend/holiday work, they appear here. You can also set a cap proactively using Pre-Approve / Set Cap.</span>
            </div>
        @else
            @if (collect($rows)->contains('status', 'pending'))
                <button type="button" class="nks-btn nks-btn--primary" wire:click="approveSelected"
                        wire:confirm="Approve selected requests for the requested hours?" wire:loading.attr="disabled">
                    Approve selected as requested
                </button>
            @endif
            <div class="oa-table-wrapper">
                <table class="oa-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Month / Project</th>
                            <th>Requested</th>
                            <th>Approved Caps</th>
                            <th>Status</th>
                            <th>Reason / Note</th>
                            <th style="width: 210px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $status = $row['status'] ?? 'pending';
                                $empName = trim(($row['user']['first_name'] ?? '') . ' ' . ($row['user']['last_name'] ?? ''));
                            @endphp
                            <tr wire:key="oa-{{ $row['id'] }}">
                                <td>
                                    @if ($status === 'pending')
                                        <input type="checkbox" wire:model="selectedRequests" value="{{ $row['id'] }}"
                                               aria-label="Select request {{ $row['id'] }} for {{ $empName }}">
                                    @endif
                                    <div class="oa-emp-name">{{ $empName ?: '—' }}</div>
                                    <div class="oa-emp-meta">
                                        {{ $row['user']['employee_number'] ?? '' }}
                                        @if (!empty($row['user']['service_type']))
                                            &middot; {{ ucfirst($row['user']['service_type']) }}
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="oa-emp-name">
                                        {{ !empty($row['month_year']) ? \Carbon\Carbon::parse($row['month_year'])->format('F Y') : '—' }}
                                    </div>
                                    <div class="oa-emp-meta">
                                        {{ $row['project']['name'] ?? ($row['project']['project_code'] ?? 'All projects') }}
                                    </div>
                                </td>
                                <td>
                                    <div>OT: <strong>{{ number_format((float) ($row['requested_hours'] ?? 0), 1) }}h</strong></div>
                                    @foreach (($row['requested_dates'] ?? []) as $date => $hours)
                                        <div class="oa-emp-meta">{{ \Carbon\Carbon::parse($date)->format('d M') }} · {{ $hours }}h</div>
                                    @endforeach
                                </td>
                                <td>
                                    @if ($status === 'approved')
                                        <div>OT Cap: <strong>{{ number_format((float) ($row['approved_hours'] ?? 0), 1) }}h</strong></div>
                                        <div class="oa-emp-meta">
                                            Wknd/Hol: {{ number_format((float) ($row['weekend_holiday_hours'] ?? 0), 1) }}h
                                            @if ($row['regular_hours_cap'] !== null)
                                                &middot; Reg Cap: {{ number_format((float) $row['regular_hours_cap'], 1) }}h
                                            @endif
                                        </div>
                                        @foreach (($row['approved_dates'] ?? []) as $date => $hours)
                                            <div class="oa-emp-meta">{{ \Carbon\Carbon::parse($date)->format('d M') }} · {{ $hours }}h</div>
                                        @endforeach
                                    @else
                                        <span class="oa-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <x-nks.badge :tone="\App\Livewire\Manager\OvertimeApprovals::statusTone($status)">
                                        {{ ucfirst($status) }}
                                    </x-nks.badge>
                                    @if (is_array($row['approved_by'] ?? null))
                                        <div class="oa-emp-meta">
                                            by {{ $row['approved_by']['first_name'] ?? '' }} {{ $row['approved_by']['last_name'] ?? '' }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <div class="oa-reason">{{ \Illuminate\Support\Str::limit($row['reason'] ?? '—', 70) }}</div>
                                    @if (!empty($row['manager_comment']))
                                        <div class="oa-emp-meta">Note: {{ \Illuminate\Support\Str::limit($row['manager_comment'], 60) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="oa-actions">
                                        @if ($status === 'pending')
                                            <button type="button" wire:click="openApprove({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--primary nks-btn--sm">
                                                <i class="fa-solid fa-check"></i> Approve
                                            </button>
                                            <button type="button" wire:click="openReject({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--danger nks-btn--sm">
                                                <i class="fa-solid fa-xmark"></i> Decline
                                            </button>
                                        @elseif ($status === 'approved')
                                            <button type="button" wire:click="openApprove({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--outline nks-btn--sm">
                                                <i class="fa-solid fa-sliders"></i> Adjust
                                            </button>
                                            <button type="button" wire:click="openRevoke({{ $row['id'] }})"
                                                    class="nks-btn nks-btn--danger nks-btn--sm">
                                                <i class="fa-solid fa-ban"></i> Revoke
                                            </button>
                                        @else
                                            <span class="oa-muted">—</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Approve / Adjust modal --}}
    @if ($showApprove)
        <div class="nks-modal-backdrop" wire:click.self="closeApprove" @keydown.escape.window="$wire.closeApprove()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Pre-Approve Overtime — {{ $approveEmployee }}</h3>
                    <button type="button" wire:click="closeApprove" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="oa-form-grid">
                        @php
                            $approvalRow = collect($rows)->firstWhere('id', $approveId);
                        @endphp
                        <p class="oa-form-full">{{ $approvalRow['project']['name'] ?? 'All projects including Other' }} · Decline with a reason if the employee needs to correct the project.</p>
                        @include('livewire.shared.overtime-dates', ['dateOptions' => $this->overtimeDateOptions(substr((string) ($approvalRow['month_year'] ?? ''), 0, 7), (int) ($approvalRow['user_id'] ?? 0))])
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Monthly Standard Hours Cap (optional)</label>
                            <input type="number" step="0.5" min="0" max="744" wire:model="approveRegularCap" class="nks-input"
                                   placeholder="Leave blank to use policy default (160h or contract)">
                        </div>
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Comment (required for changes)</label>
                            <textarea wire:model="approveComment" class="nks-textarea"
                                      placeholder="Notes shown at the bottom of the employee's timesheet."></textarea>
                        </div>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeApprove" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitApprove" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitApprove">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="submitApprove"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitApprove"></span>
                        Save Pre-Approval
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Decline modal --}}
    @if ($showReject)
        <div class="nks-modal-backdrop" wire:click.self="closeReject" @keydown.escape.window="$wire.closeReject()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Decline Request — {{ $rejectEmployee }}</h3>
                    <button type="button" wire:click="closeReject" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">Reason <span class="nks-required">*</span></label>
                        <textarea wire:model="rejectComment" class="nks-textarea"
                                  placeholder="Explain why this overtime or weekend request is declined."></textarea>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeReject" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitReject" class="nks-btn nks-btn--danger">
                        <i class="fa-solid fa-xmark"></i> Decline
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Proactive Grant / Cap modal --}}
    @if ($showGrant)
        <div class="nks-modal-backdrop" wire:click.self="closeGrant" @keydown.escape.window="$wire.closeGrant()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Pre-Approve / Cap Employee Hours</h3>
                    <button type="button" wire:click="closeGrant" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="oa-form-grid">
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Employee <span class="nks-required">*</span></label>
                            <select wire:model.live="grantForm.user_id" class="nks-select">
                                <option value="">Select employee</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp['id'] }}">
                                        {{ $emp['first_name'] }} {{ $emp['last_name'] }} &middot; {{ $emp['employee_number'] ?? '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Project (optional)</label>
                            <select wire:model="grantForm.project_id" class="nks-select">
                                <option value="">All assigned projects</option>
                                @foreach ($projects as $proj)
                                    <option value="{{ $proj['id'] }}">{{ $proj['name'] }} ({{ $proj['project_code'] }})</option>
                                @endforeach
                            </select>
                        </div>
                        @include('livewire.shared.overtime-dates', ['dateOptions' => $this->overtimeDateOptions($month, (int) ($grantForm['user_id'] ?? 0))])
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Standard Hours Cap (optional)</label>
                            <input type="number" step="0.5" min="0" max="744" wire:model="grantForm.regular_hours_cap" class="nks-input"
                                   placeholder="Leave blank to use policy default">
                        </div>
                        <div class="nks-field oa-form-full">
                            <label class="nks-label">Note / Reason (required)</label>
                            <textarea wire:model="grantForm.comment" class="nks-textarea"
                                      placeholder="E.g. Approved for weekend migration and evening troubleshooting."></textarea>
                        </div>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeGrant" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitGrant" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitGrant">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="submitGrant"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitGrant"></span>
                        Save Pre-Approval
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Revoke modal --}}
    @if ($showRevoke)
        <div class="nks-modal-backdrop" wire:click.self="closeRevoke" @keydown.escape.window="$wire.closeRevoke()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Revoke Pre-Approval</h3>
                    <button type="button" wire:click="closeRevoke" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <p style="font-size: 13px; line-height: 1.55;">
                        Revoke overtime &amp; weekend pre-approval for <strong>{{ $revokeEmployee }}</strong>?
                        They will not be able to submit unapproved overtime or weekend hours.
                    </p>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeRevoke" class="nks-btn nks-btn--outline">Keep Active</button>
                    <button type="button" wire:click="confirmRevoke" class="nks-btn nks-btn--danger">
                        <i class="fa-solid fa-ban"></i> Revoke
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>