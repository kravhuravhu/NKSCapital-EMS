<div class="page-profile" wire:init="load">
    <x-nks.loading-overlay :loading="$loading" targets="load" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    @if ($loading)
        <div class="panel" style="min-height: 400px;"></div>
    @else
        {{-- Tabs --}}
        <nav class="nks-tabs">
            <button type="button"
                    wire:click="switchTab('personal')"
                    class="nks-tab {{ $activeTab === 'personal' ? 'is-active' : '' }}">
                Personal Info
            </button>
            <button type="button"
                    wire:click="switchTab('security')"
                    class="nks-tab {{ $activeTab === 'security' ? 'is-active' : '' }}">
                Security Settings
            </button>
        </nav>

        @if ($activeTab === 'personal')
            @php
                $fullName = $profile['full_name'] ?? '';
                $initials = collect(explode(' ', trim($fullName)))
                    ->filter()
                    ->take(2)
                    ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
                    ->implode('');
            @endphp

            <div class="pf-layout">
                <div class="pf-left">
                    {{-- Hero --}}
                    <div class="panel pf-hero">
                        <div class="pf-photo-block">
                            <div class="pf-avatar">
                                @if (! empty($profile['has_custom_photo']))
                                    <img src="{{ $profile['profile_photo_url'] }}" alt="{{ $fullName }}">
                                @else
                                    <span class="pf-avatar-initials">{{ $initials ?: '–' }}</span>
                                @endif
                            </div>
                            <label class="nks-btn nks-btn--outline nks-btn--sm pf-photo-btn">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                Change photo
                                <input type="file" wire:model="photo" accept="image/*" hidden>
                            </label>
                            @if ($photo)
                                <button type="button" wire:click="uploadPhoto"
                                        class="nks-btn nks-btn--primary nks-btn--sm"
                                        wire:loading.attr="disabled" wire:target="uploadPhoto">
                                    <i class="fa-solid fa-check" wire:loading.remove wire:target="uploadPhoto"></i>
                                    <span class="nks-btn-spinner" wire:loading wire:target="uploadPhoto"></span>
                                    Save photo
                                </button>
                            @endif
                            <span class="pf-photo-hint">JPG, PNG up to 5 MB</span>
                        </div>

                        <div class="pf-hero-details">
                            <h1>{{ $fullName ?: '-' }}</h1>
                            <p class="pf-hero-role">
                                {{ $profile['position'] ?? '-' }}
                                @if (! empty($profile['department']))
                                    &middot; {{ $profile['department'] }}
                                @endif
                            </p>

                            <div class="pf-hero-chips">
                                <span class="pf-chip">
                                    <i class="fa-solid fa-hashtag" aria-hidden="true"></i>
                                    {{ $profile['employee_number'] ?? '-' }}
                                </span>
                                @if (! empty($profile['employee_type']))
                                    <span class="pf-chip">{{ strtoupper($profile['employee_type']) }}</span>
                                @endif
                                @if (! empty($profile['service_type']))
                                    <span class="pf-chip">{{ ucfirst($profile['service_type']) }}</span>
                                @endif
                                <span class="pf-chip">
                                    <i class="fa-solid fa-clock" aria-hidden="true"></i>
                                    {{ $this->tenure() }} with the company
                                </span>
                            </div>

                            <div class="pf-hero-actions">
                                <button type="button" wire:click="openEdit" class="nks-btn nks-btn--outline nks-btn--sm">
                                    <i class="fa-solid fa-pen"></i>
                                    Edit contact info
                                </button>
                                <button type="button" wire:click="openRequestUpdate" class="nks-btn nks-btn--ghost nks-btn--sm">
                                    <i class="fa-solid fa-paper-plane"></i>
                                    Request an update
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Identity & Contact Details --}}
                    <div class="panel">
                        <h2>Identity &amp; Contact Details</h2>
                        <dl class="pf-details">
                            <div>
                                <dt>Full name</dt>
                                <dd>{{ $fullName ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt>Employee number</dt>
                                <dd>{{ $profile['employee_number'] ?? '-' }}</dd>
                            </div>
                            <div x-data="{ shown: false }">
                                <dt>ID number</dt>
                                <dd style="display: flex; align-items: center; gap: 8px;">
                                    <span x-show="!shown">••••••••</span>
                                    <span x-show="shown" x-cloak>{{ $profile['id_number'] ?? 'Not set' }}</span>
                                    <button type="button" @click="shown = !shown"
                                            class="nks-btn nks-btn--ghost nks-btn--sm"
                                            style="padding: 2px 6px;"
                                            aria-label="Toggle ID number visibility">
                                        <i class="fa-solid" :class="shown ? 'fa-eye-slash' : 'fa-eye'"></i>
                                    </button>
                                </dd>
                            </div>
                            <div>
                                <dt>Work email</dt>
                                <dd>{{ $profile['email'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Company email</dt>
                                <dd>{{ $profile['company_email'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Phone</dt>
                                <dd>{{ $profile['phone'] ?? 'Not set' }}</dd>
                            </div>
                            <div class="pf-full">
                                <dt>Home address</dt>
                                <dd>{{ $profile['address'] ?? 'Not set' }}</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Emergency Contact --}}
                    <div class="panel">
                        <h2>Emergency Contact</h2>
                        <dl class="pf-details pf-details--compact">
                            <div>
                                <dt>Name</dt>
                                <dd>{{ $profile['emergency_contact_name'] ?? 'Not set' }}</dd>
                            </div>
                            <div>
                                <dt>Phone</dt>
                                <dd>{{ $profile['emergency_contact_phone'] ?? 'Not set' }}</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Employment & Placement --}}
                    <div class="panel">
                        <h2>Employment &amp; Placement</h2>
                        <dl class="pf-details pf-details--compact">
                            <div>
                                <dt>Role</dt>
                                <dd>{{ $profile['role'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Employee classification</dt>
                                <dd>{{ $profile['employee_classification'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Timesheet arrangement</dt>
                                <dd>
                                    @php
                                        $arrangement = match ($profile['employee_type'] ?? null) {
                                            'pr' => 'Projects (PR)',
                                            'ps' => 'Professional Services (PS)',
                                            default => $profile['employee_type'] ?? '—',
                                        };
                                    @endphp
                                    {{ $arrangement }}
                                </dd>
                            </div>
                            <div>
                                <dt>Department</dt>
                                <dd>{{ $profile['department'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Position</dt>
                                <dd>{{ $profile['position'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Manager</dt>
                                <dd>
                                    {{ $profile['manager'] ?? '-' }}
                                    @if (! empty($profile['manager_email']))
                                        <br><small>{{ $profile['manager_email'] }}</small>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Client</dt>
                                <dd>{{ $profile['client'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Project</dt>
                                <dd>{{ $profile['project'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt>Hire date</dt>
                                <dd>
                                    {{ ! empty($profile['hire_date']) ? \Carbon\Carbon::parse($profile['hire_date'])->format('d M Y') : '-' }}
                                </dd>
                            </div>
                            <div>
                                <dt>Tenure</dt>
                                <dd>{{ $this->tenure() }}</dd>
                            </div>
                            <div>
                                <dt>Status</dt>
                                <dd>
                                    <x-nks.badge :tone="! empty($profile['is_active']) ? 'success' : 'muted'">
                                        {{ ! empty($profile['is_active']) ? 'Active' : 'Inactive' }}
                                    </x-nks.badge>
                                </dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Onboarding Checklist --}}
                    @if (! empty($profile['onboarding_items']) && count($profile['onboarding_items']) > 0)
                        <div class="panel">
                            <h2>Onboarding Checklist</h2>
                            <ul class="pf-onboarding">
                                @foreach ($profile['onboarding_items'] as $item)
                                    @php
                                        $status = $item['status'] ?? 'pending';
                                        $tone = match ($status) {
                                            'completed', 'done' => 'success',
                                            'in_progress', 'started' => 'gold',
                                            'skipped', 'waived' => 'muted',
                                            default => 'muted',
                                        };
                                    @endphp
                                    <li class="pf-onboarding-item" wire:key="onb-{{ $item['id'] ?? $loop->index }}">
                                        <div class="pf-onboarding-body">
                                            <strong>{{ $item['name'] ?? $item['title'] ?? 'Task' }}</strong>
                                            @if (! empty($item['description']))
                                                <span>{{ $item['description'] }}</span>
                                            @endif
                                        </div>
                                        <x-nks.badge :tone="$tone">
                                            {{ ucfirst(str_replace('_', ' ', $status)) }}
                                        </x-nks.badge>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <div class="pf-right">
                    {{-- Contract Summary --}}
                    @if (! empty($contract))
                        <div class="panel">
                            <div class="pf-panel-head">
                                <h2>Contract Summary</h2>
                                <button type="button" wire:click="openRequestUpdate"
                                        class="nks-btn nks-btn--ghost nks-btn--sm">
                                    <i class="fa-solid fa-paper-plane"></i>
                                    Request an update
                                </button>
                            </div>
                            <dl class="pf-details pf-details--compact">
                                <div><dt>Type</dt><dd>{{ $contract['type'] }}</dd></div>
                                <div><dt>Effective</dt><dd>{{ $contract['start'] }}</dd></div>
                                <div><dt>Expires</dt><dd>{{ $contract['end'] }}</dd></div>
                                <div><dt>Notice</dt><dd>{{ $contract['notice'] }}</dd></div>
                                <div><dt>Salary</dt><dd>{{ $contract['salary'] }}</dd></div>
                                <div>
                                    <dt>Status</dt>
                                    <dd>
                                        <x-nks.badge :tone="$contract['status'] === 'active' ? 'success' : 'muted'">
                                            {{ ucfirst($contract['status']) }}
                                        </x-nks.badge>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    @endif

                    {{-- Leave Balances --}}
                    <div class="panel">
                        <h2>Leave Balances</h2>
                        @if (! empty($profile['leave_balances']) && is_array($profile['leave_balances']) && count($profile['leave_balances']) > 0)
                            <dl class="pf-details pf-details--compact">
                                @foreach ($profile['leave_balances'] as $leave)
                                    <div wire:key="lb-{{ $loop->index }}">
                                        <dt>{{ ucfirst($leave['type'] ?? 'Leave') }}</dt>
                                        <dd>
                                            {{ (float) ($leave['available'] ?? 0) }} / {{ (float) ($leave['entitlement'] ?? 0) }} days
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <dl class="pf-details pf-details--compact">
                                <div>
                                    <dt>Annual</dt>
                                    <dd>{{ (float) ($profile['leave_balance_annual'] ?? 0) }} days remaining</dd>
                                </div>
                            </dl>
                        @endif
                        <a href="{{ route('portal.employee.leave') }}" wire:navigate
                           class="nks-btn nks-btn--ghost nks-btn--sm" style="margin-top: 8px;">
                            <i class="fa-solid fa-umbrella-beach"></i>
                            Apply for leave
                        </a>
                    </div>

                    {{-- My Documents --}}
                    <a href="{{ route('portal.employee.documents') }}" wire:navigate class="panel pf-quick-link">
                        <div class="pf-quick-link-icon"><i class="fa-solid fa-file-lines"></i></div>
                        <div class="pf-quick-link-body">
                            <strong>My documents</strong>
                            <span>Contracts, payslips, policies</span>
                        </div>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>

            @if ($canManageSignature)
                @include('livewire.employee.approval-signature')
            @endif
        @else
            @livewire('employee.security', ['embedded' => true])
        @endif
    @endif

    {{-- Edit Contact Modal --}}
    @if ($showEdit)
        <div class="nks-modal-backdrop" wire:click.self="closeEdit" @keydown.escape.window="$wire.closeEdit()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Edit contact information</h3>
                    <button type="button" wire:click="closeEdit" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">Phone</label>
                        <input type="text" wire:model="editForm.phone" class="nks-input">
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Home address</label>
                        <textarea wire:model="editForm.address" class="nks-textarea"></textarea>
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Emergency contact name</label>
                        <input type="text" wire:model="editForm.emergency_contact_name" class="nks-input">
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Emergency contact phone</label>
                        <input type="text" wire:model="editForm.emergency_contact_phone" class="nks-input">
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeEdit" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="saveEdit" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="saveEdit">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="saveEdit"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="saveEdit"></span>
                        Save
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Request an Update Modal --}}
    @if ($showRequestUpdate)
        <div class="nks-modal-backdrop" wire:click.self="closeRequestUpdate" @keydown.escape.window="$wire.closeRequestUpdate()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Request an update</h3>
                    <button type="button" wire:click="closeRequestUpdate" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <p style="font-size: 12px; color: var(--nks-muted); margin-bottom: 14px;">
                        Some fields are managed by HR. Tell us what needs updating and why, and HR will review the change.
                    </p>
                    <div class="nks-field">
                        <label class="nks-label">Field <span class="nks-required">*</span></label>
                        <select wire:model="requestForm.field" class="nks-select">
                            <option value="Legal Name">Legal Name</option>
                            <option value="Employee Number">Employee Number</option>
                            <option value="ID Number">ID Number</option>
                            <option value="Work Email">Work Email</option>
                            <option value="Company Email">Company Email</option>
                            <option value="Position">Position</option>
                            <option value="Department">Department</option>
                            <option value="Manager">Manager</option>
                            <option value="Contract Details">Contract Details</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Requested value <span class="nks-required">*</span></label>
                        <textarea wire:model="requestForm.requested_value" class="nks-textarea"
                                  placeholder="What should it be changed to?"></textarea>
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Reason (optional)</label>
                        <textarea wire:model="requestForm.reason" class="nks-textarea"
                                  placeholder="Why does this need to change?"></textarea>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeRequestUpdate" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitRequestUpdate" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitRequestUpdate">
                        <i class="fa-solid fa-paper-plane" wire:loading.remove wire:target="submitRequestUpdate"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitRequestUpdate"></span>
                        Send request
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>