<div class="page-timesheet-config" wire:init="initPage">
    <x-nks.loading-overlay :loading="$loading" targets="initPage,load" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    <div class="panel tc-panel">
        <div class="tc-header">
            <i class="fa-solid fa-business-time tc-header-icon"></i>
            <div>
                <h2>Timesheet Policies</h2>
                <p>Configure working hours, 160h fixed arrangements, client contractor contracts (e.g. Vodacom/VC), and overtime/weekend rules</p>
            </div>
            <button type="button" wire:click="openCreate" class="nks-btn nks-btn--primary tc-create-btn">
                <i class="fa-solid fa-plus"></i>
                Add Client / Custom Policy
            </button>
        </div>

        @if ($loading)
            <x-nks.spinner block label="Loading timesheet policies..." />
        @elseif (count($configs) === 0)
            <div class="tc-empty">
                <i class="fa-solid fa-business-time"></i>
                <strong>No timesheet policies found</strong>
                <span>Run the timesheet_configs SQL seed or click Add Client / Custom Policy.</span>
            </div>
        @else
            <div class="tc-grid">
                @foreach ($configs as $cfg)
                    @php $arr = $cfg['timesheet_arrangement'] ?? 'permanent'; @endphp
                    <article class="tc-card" wire:key="tc-{{ $cfg['id'] }}">
                        <header class="tc-card-head">
                            <div class="tc-card-icon">
                                <i class="fa-solid fa-clock"></i>
                            </div>
                            <div class="tc-card-title">
                                <h3>{{ $cfg['label'] ?? 'Policy' }}</h3>
                                <span class="tc-card-sub">
                                    @if (!empty($cfg['client']))
                                        Client: {{ $cfg['client']['company_name'] }} &middot;
                                    @endif
                                    {{ strtoupper($cfg['employee_type'] ?? 'all') }} / {{ ucfirst($cfg['service_type'] ?? 'all') }}
                                </span>
                            </div>
                            <x-nks.badge :tone="\App\Livewire\Director\TimesheetConfigPage::arrangementTone($arr)">
                                {{ \App\Livewire\Director\TimesheetConfigPage::arrangementLabel($arr) }}
                            </x-nks.badge>
                        </header>

                        <dl class="tc-card-meta">
                            <div>
                                <dt>Monthly Baseline</dt>
                                <dd>
                                    @if ($arr === 'general_contractor' || ($cfg['fixed_monthly_hours'] ?? null) === null)
                                        Actual hours
                                    @else
                                        {{ number_format((float) ($cfg['fixed_monthly_hours'] ?? 0), 0) }}h fixed
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Daily Standard / Max</dt>
                                <dd>{{ number_format((float) $cfg['daily_regular_hours'], 1) }}h / {{ number_format((float) $cfg['max_hours_per_day'], 0) }}h</dd>
                            </div>
                            <div>
                                <dt>Default OT Cap</dt>
                                <dd>{{ number_format((float) $cfg['max_overtime_hours_monthly'], 1) }}h / mo</dd>
                            </div>
                            <div>
                                <dt>Deadline</dt>
                                <dd>Day {{ (int) ($cfg['submission_deadline_day'] ?? 29) }}</dd>
                            </div>
                        </dl>

                        <div class="tc-card-badges">
                            @if (!empty($cfg['require_overtime_pre_approval']))
                                <span class="tc-chip">OT pre-approval required</span>
                            @endif
                            @if (!empty($cfg['require_weekend_holiday_pre_approval']))
                                <span class="tc-chip">Weekend/Holiday pre-approval</span>
                            @endif
                            @if (!empty($cfg['allow_wfh']))
                                <span class="tc-chip">WFH enabled</span>
                            @endif
                        </div>

                        @if (!empty($cfg['description']))
                            <p class="tc-card-desc">{{ $cfg['description'] }}</p>
                        @endif

                        <footer class="tc-card-foot">
                            <button type="button" wire:click="openEdit({{ $cfg['id'] }})" class="nks-btn nks-btn--outline nks-btn--sm">
                                <i class="fa-solid fa-pen"></i>
                                Edit Policy
                            </button>
                        </footer>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    <div class="panel tc-panel">
        <div class="tc-header">
            <i class="fa-solid fa-user-check tc-header-icon"></i>
            <div>
                <h2>Per-Employee Policy Override</h2>
                <p>Assign a specific policy (such as VC 160h Contractor) to an individual employee or internal contractor</p>
            </div>
            <div class="tc-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text"
                       wire:model.live.debounce.400ms="employeeSearch"
                       class="tc-search-input"
                       placeholder="Search employee...">
            </div>
        </div>

        @if ($employeesLoading)
            <x-nks.spinner block label="Loading employees..." />
        @elseif (count($employees) === 0)
            <div class="tc-empty">
                <i class="fa-solid fa-users-slash"></i>
                <strong>No employees found</strong>
            </div>
        @else
            <div class="tc-table-wrapper">
                <table class="tc-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Type</th>
                            <th>Service</th>
                            <th>Assigned Policy</th>
                            <th style="width: 160px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($employees as $emp)
                            @php $name = trim(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')); @endphp
                            <tr wire:key="tc-emp-{{ $emp['id'] }}">
                                <td>
                                    <div class="tc-emp-name">{{ $name ?: '—' }}</div>
                                    <div class="tc-emp-meta">{{ $emp['employee_number'] ?? '' }}</div>
                                </td>
                                <td><x-nks.badge tone="blue">{{ strtoupper($emp['employee_type'] ?? '—') }}</x-nks.badge></td>
                                <td>{{ ucfirst($emp['service_type'] ?? '—') }}</td>
                                <td>{{ $this->policyNameFor($emp['timesheet_config_id'] ?? null) }}</td>
                                <td>
                                    <button type="button"
                                            wire:click="openAssign({{ $emp['id'] }}, '{{ addslashes($name) }}', {{ $emp['timesheet_config_id'] ?? 'null' }})"
                                            class="nks-btn nks-btn--outline nks-btn--sm">
                                        <i class="fa-solid fa-sliders"></i>
                                        Set Policy
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Create / Edit Policy Modal --}}
    @if ($showCreate || $showEdit)
        <div class="nks-modal-backdrop" wire:click.self="{{ $showCreate ? 'closeCreate' : 'closeEdit' }}"
             @keydown.escape.window="$wire.{{ $showCreate ? 'closeCreate' : 'closeEdit' }}()">
            <div class="nks-modal nks-modal--lg" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>{{ $showCreate ? 'Add Timesheet Policy' : 'Edit Timesheet Policy' }}</h3>
                    <button type="button" wire:click="{{ $showCreate ? 'closeCreate' : 'closeEdit' }}" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="tc-form-grid">
                        <div class="nks-field tc-form-full">
                            <label class="nks-label">Policy Label <span class="nks-required">*</span></label>
                            <input type="text" wire:model="form.label" class="nks-input"
                                   placeholder="e.g. VC Independent Contractor (Vodacom)">
                        </div>

                        @if ($showCreate)
                            <div class="nks-field">
                                <label class="nks-label">Client (optional)</label>
                                <select wire:model="form.client_id" class="nks-select">
                                    <option value="">All / Internal</option>
                                    @foreach ($clients as $c)
                                        <option value="{{ $c['id'] }}">{{ $c['company_name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="nks-field">
                                <label class="nks-label">Employee Type</label>
                                <select wire:model="form.employee_type" class="nks-select">
                                    <option value="all">All (PS &amp; PR)</option>
                                    <option value="ps">PS (Professional Services)</option>
                                    <option value="pr">PR (Projects)</option>
                                </select>
                            </div>
                            <div class="nks-field">
                                <label class="nks-label">Service Type</label>
                                <select wire:model="form.service_type" class="nks-select">
                                    <option value="all">All</option>
                                    <option value="permanent">Permanent</option>
                                    <option value="contractor">Independent Contractor</option>
                                    <option value="temporary">Temporary</option>
                                    <option value="intern">Intern</option>
                                </select>
                            </div>
                        @endif

                        <div class="nks-field">
                            <label class="nks-label">Timesheet Arrangement</label>
                            <select wire:model.live="form.timesheet_arrangement" class="nks-select">
                                <option value="permanent">1. Permanent Employee (160h Fixed)</option>
                                <option value="client_contractor_160">2. Client Independent Contractor (160h Fixed)</option>
                                <option value="general_contractor">3. General Independent Contractor (Actual Hours)</option>
                            </select>
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Fixed Monthly Hours</label>
                            <input type="number" step="0.5" min="0" max="744" wire:model="form.fixed_monthly_hours"
                                   class="nks-input" @disabled(($form['timesheet_arrangement'] ?? '') === 'general_contractor')>
                            <span class="nks-help">160 for Permanent &amp; Client-Contract Contractors; blank for General Contractors.</span>
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Daily Standard Hours</label>
                            <input type="number" step="0.5" min="1" max="24" wire:model="form.daily_regular_hours" class="nks-input">
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Max Hours Per Day</label>
                            <input type="number" step="0.5" min="1" max="24" wire:model="form.max_hours_per_day" class="nks-input">
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Default Monthly Overtime Cap</label>
                            <input type="number" step="0.5" min="0" max="300" wire:model="form.max_overtime_hours_monthly" class="nks-input">
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Submission Deadline Day</label>
                            <input type="number" min="1" max="31" wire:model="form.submission_deadline_day" class="nks-input">
                        </div>

                        <div class="nks-field">
                            <label class="nks-label">Close Month After (days)</label>
                            <input type="number" min="0" max="365" wire:model="form.close_after_days" class="nks-input">
                        </div>

                        <div class="tc-checkboxes tc-form-full">
                            <label class="nks-checkbox">
                                <input type="checkbox" wire:model="form.require_overtime_pre_approval">
                                <span>Require manager pre-approval for overtime</span>
                            </label>
                            <label class="nks-checkbox">
                                <input type="checkbox" wire:model="form.require_weekend_holiday_pre_approval">
                                <span>Require manager pre-approval for weekend &amp; public holiday work</span>
                            </label>
                            <label class="nks-checkbox">
                                <input type="checkbox" wire:model="form.allow_wfh">
                                <span>Allow Work From Home (WFH)</span>
                            </label>
                            <label class="nks-checkbox">
                                <input type="checkbox" wire:model="form.allow_future_entries">
                                <span>Allow future date entries</span>
                            </label>
                        </div>

                        <div class="nks-field tc-form-full">
                            <label class="nks-label">Description</label>
                            <textarea wire:model="form.description" class="nks-textarea"></textarea>
                        </div>

                        <div class="nks-field tc-form-full">
                            <label class="nks-label">Your Password <span class="nks-required">*</span></label>
                            <input type="password" wire:model="savePassword" class="nks-input" autocomplete="current-password">
                        </div>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="{{ $showCreate ? 'closeCreate' : 'closeEdit' }}" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="{{ $showCreate ? 'submitCreate' : 'save' }}" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitCreate,save">
                        <i class="fa-solid fa-check"></i>
                        {{ $showCreate ? 'Create Policy' : 'Save Policy' }}
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Assign Policy to Employee Modal --}}
    @if ($showAssign)
        <div class="nks-modal-backdrop" wire:click.self="closeAssign" @keydown.escape.window="$wire.closeAssign()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Set Policy — {{ $assignUserName }}</h3>
                    <button type="button" wire:click="closeAssign" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">Timesheet Policy</label>
                        <select wire:model="assignConfigId" class="nks-select">
                            <option value="">Automatic (by employee/client/service type)</option>
                            @foreach ($configs as $c)
                                <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
                            @endforeach
                        </select>
                        <span class="nks-help">Use this to place an internal contractor on a client contract like VC (160h fixed).</span>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeAssign" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitAssign" class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-check"></i> Save
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>