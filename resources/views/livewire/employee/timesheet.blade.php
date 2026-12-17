<div class="page-timesheets" wire:init="load">
    <x-nks.loading-overlay :loading="$loading" targets="load,updatedMonthYear" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    @if ($loading)
        <div class="panel ts-panel">
            <div class="nks-card-empty" style="padding: 60px 24px;">
                <i class="fa-solid fa-circle-notch fa-spin" style="color: var(--nks-gold);"></i>
                <p>Loading timesheet...</p>
            </div>
        </div>
    @else
        <div class="panel ts-panel">

            <div class="ts-header">
                <i class="fa-solid fa-clipboard-list ts-header-icon" aria-hidden="true"></i>

                <h2 class="ts-header-title">
                    {{ \Carbon\Carbon::parse($monthYear)->format('F Y') }} Timesheet
                </h2>

                <span class="nks-badge nks-badge--{{ $timesheet ? 'gold' : 'muted' }} ts-header-status">
                    {{ $timesheet ? ucfirst(str_replace('_', ' ', $timesheet['status'])) : 'Draft' }}
                </span>

                <span class="ts-header-deadline">
                    Deadline: {{ $this->submissionDeadline->format('d F Y') }}
                </span>

                <input type="month" wire:model.live="monthYear" class="ts-header-month">
            </div>

            @if ($this->deadlineInfo)
                @php $dl = $this->deadlineInfo; @endphp
                @if ($dl['closed'])
                    <x-nks.notice tone="danger" icon="fa-solid fa-lock" title="This month is closed">
                        {{ $dl['closed'] }}
                    </x-nks.notice>
                @elseif ($dl['late'])
                    <x-nks.notice tone="danger" icon="fa-solid fa-clock" title="Timesheet overdue">
                        It was due on {{ $dl['date'] }} ({{ abs($dl['days']) }} {{ \Illuminate\Support\Str::plural('day', abs($dl['days'])) }} ago). Submit it as soon as you can; your approver is told when a timesheet is late.
                    </x-nks.notice>
                @elseif ($dl['days'] <= 3)
                    <x-nks.notice icon="fa-solid fa-clock" title="Timesheet due {{ $dl['days'] === 0 ? 'today' : 'on ' . $dl['date'] }}">
                        {{ $dl['days'] === 0 ? 'Submit it before the day ends.' : $dl['days'] . ' ' . \Illuminate\Support\Str::plural('day', $dl['days']) . ' left.' }}
                    </x-nks.notice>
                @endif
            @endif

            @if (count($this->holidaysInMonth) > 0)
                <x-nks.notice icon="fa-solid fa-calendar-day" title="Public holidays this month">
                    {{ collect($this->holidaysInMonth)->map(fn ($name, $date) => $name . ' (' . \Carbon\Carbon::parse($date)->format('d M') . ')')->implode(', ') }}.
                    They are listed on the timesheet and are not part of the working-days target.
                </x-nks.notice>
            @endif

            @if ($timesheet && ($timesheet['status'] ?? '') === 'rejected')
                <x-nks.notice tone="danger" icon="fa-solid fa-circle-exclamation" title="This timesheet was rejected">
                    {{ $timesheet['rejection_reason'] ?? 'No reason was given.' }}
                    Update the rows and submit again.
                </x-nks.notice>
            @elseif ($timesheet && $workflow === 'pr' && ! $editable)
                <x-nks.notice icon="fa-solid fa-lock" title="Timesheet locked">
                    This timesheet is {{ str_replace('_', ' ', $timesheet['status']) }} and cannot be edited.
                    @if (in_array($timesheet['status'], ['pending_l1', 'pending_l2'], true))
                        Recall it if you need to make changes.
                    @endif
                </x-nks.notice>
            @endif

            @if (count($this->leaveDayGroups) > 0)
                <div class="ts-leave-banner">
                    <div class="ts-leave-banner-icon">
                        <i class="fa-solid fa-umbrella-beach" aria-hidden="true"></i>
                    </div>
                    <div class="ts-leave-banner-body">
                        <strong>Leave recorded this month</strong>
                        <div class="ts-leave-banner-chips">
                            @foreach ($this->leaveDayGroups as $group)
                                <span class="ts-leave-chip">
                                    <i class="fa-solid fa-circle" aria-hidden="true"></i>
                                    {{ $group['same_day']
                                        ? $group['start']
                                        : $group['start'] . ' to ' . $group['end'] }}
                                    &middot; {{ ucfirst($group['type']) }}
                                </span>
                            @endforeach
                        </div>
                        <p>These days appear on the timesheet as leave rows, are submitted with it, and are excluded from the working-days target.</p>
                    </div>
                </div>
            @endif

            @if ($this->overtimeHours > 0 && ! $this->canLogOvertime)
                <x-nks.notice tone="danger" icon="fa-solid fa-triangle-exclamation" title="Overtime is no longer authorized">
                    This draft still contains {{ self::formatHours($this->overtimeHours) }} overtime hours, but no active pre-approval is available. The saved row is preserved; remove or adjust those hours before saving or submitting again.
                </x-nks.notice>
            @endif

            <div class="ts-metrics">
                <div class="ts-metric">
                    <div class="ts-metric-label">Standard hours</div>
                    <div class="ts-metric-value">{{ self::formatHours($this->standardHours) }}</div>
                </div>
                <div class="ts-metric">
                    <div class="ts-metric-label">Overtime</div>
                    <div class="ts-metric-value ts-metric-value--overtime">{{ self::formatHours($this->overtimeHours) }}</div>
                </div>
                <div class="ts-metric">
                    <div class="ts-metric-label">Weekend / Holiday</div>
                    <div class="ts-metric-value ts-metric-value--overtime">{{ self::formatHours($this->weekendHolidayHours) }}</div>
                </div>
                <div class="ts-metric">
                    <div class="ts-metric-label">Leave days</div>
                    <div class="ts-metric-value ts-metric-value--leave">{{ (int) $this->leaveTaken }} {{ \Illuminate\Support\Str::plural('day', (int) $this->leaveTaken) }}</div>
                </div>
                <div class="ts-metric ts-metric--progress">
                    <div class="ts-progress-head">
                        <div class="ts-progress-labels">
                            <span class="ts-metric-label">Progress</span>
                            <span class="ts-metric-sub">
                                {{ $this->workingDaysCompleted }} of {{ $this->workingDaysTarget }} working days
                                @if ($this->targetHoursLabel)
                                    &middot; {{ $this->targetHoursLabel }} target
                                @endif
                            </span>
                        </div>
                        <span class="ts-progress-percent">
                            @if ($this->targetHours !== null)
                                {{ $this->progressPercent }}%
                            @else
                                N/A
                            @endif
                        </span>
                    </div>
                    @if ($this->targetHours !== null)
                        <div class="ts-progress-bar">
                            <div class="ts-progress-fill" style="width: {{ $this->progressPercent }}%"></div>
                        </div>
                    @else
                        <div class="ts-progress-bar" style="opacity: 0.3;">
                            <div class="ts-progress-fill" style="width: 100%"></div>
                        </div>
                    @endif
                </div>
            </div>

            @if ($selection && ($selection['groups'] || $selection['error']))
                <section class="border rounded p-3 mb-3 small" aria-live="polite">
                    <strong>Timesheet templates</strong>
                    @foreach ($selection['groups'] as $group)
                        <div>{{ $group['name'] }} · {{ implode(', ', $group['projects']) }} — {{ $group['label'] }}</div>
                    @endforeach
                    @if ($workflow === 'pr' && count($selection['groups']) > 1)
                        <div>The combined internal PDF uses the standard layout to keep client branding separate.</div>
                    @elseif (collect($selection['groups'])->contains('template_id', '!=', null))
                        <div>Uploaded files are references. Generated PDFs still use the standard layout.</div>
                    @endif
                    @if ($selection['error'])
                        <div class="text-danger">{{ $selection['error'] }}</div>
                    @endif
                </section>
            @endif

            <div class="ts-table-wrapper">
                <table class="ts-table">
                    <colgroup>
                        <col style="width: 8%">   {{-- Date --}}
                        <col style="width: 5%">   {{-- Day --}}
                        <col style="width: 13%">  {{-- Project --}}
                        <col style="width: 17%">  {{-- Description --}}
                        <col style="width: 6%">   {{-- WFH --}}
                        <col style="width: 10%">  {{-- Standard --}}
                        <col style="width: 10%">  {{-- Overtime --}}
                        <col style="width: 11%">  {{-- Weekend / Holiday --}}
                        <col style="width: 9%">   {{-- Total --}}
                        <col style="width: 11%">  {{-- Actions --}}
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Task / Project</th>
                            <th>Description</th>
                            <th>WFH</th>
                            <th>STD Hours</th>
                            <th>Overtime</th>
                            <th>Weekend/Hol</th>
                            <th>Total</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->displayRows as $row)
                            @if ($row['kind'] === 'leave')
                                <tr class="is-leave-row" wire:key="leave-{{ $row['date'] }}">
                                    <td class="ts-td-date">{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                                    <td class="ts-td-day">{{ \Carbon\Carbon::parse($row['date'])->format('D') }}</td>
                                    <td colspan="3">
                                        <span class="ts-leave-badge">
                                            <i class="fa-solid fa-umbrella-beach" aria-hidden="true"></i>
                                            {{ $row['info']['label'] ?? 'On leave' }}
                                        </span>
                                    </td>
                                    @php
                                        $credit = (float) ($row['info']['standard_hours'] ?? 0);
                                    @endphp
                                    <td class="text-muted">{{ $credit > 0 ? self::formatHours($credit) : '—' }}</td>
                                    <td colspan="2"></td>
                                    <td class="ts-td-total text-muted">{{ $credit > 0 ? self::formatHours($credit) : '—' }}</td>
                                    <td></td>
                                </tr>
                            @elseif ($row['kind'] === 'holiday')
                                <tr class="is-holiday-row" wire:key="holiday-{{ $row['date'] }}">
                                    <td class="ts-td-date">{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                                    <td class="ts-td-day">{{ \Carbon\Carbon::parse($row['date'])->format('D') }}</td>
                                    <td colspan="6">
                                        <span class="ts-leave-badge">
                                            <i class="fa-solid fa-calendar-day" aria-hidden="true"></i>
                                            Public holiday: {{ $row['name'] }}
                                        </span>
                                    </td>
                                    <td class="ts-td-total">&mdash;</td>
                                    <td></td>
                                </tr>
                            @else
                                @php
                                    $index = $row['index'];
                                    $entry = $entries[$index];
                                    $isWh = $this->isWeekendOrHoliday($entry['work_date'] ?? null);
                                    $canLogOt = $this->canLogOvertime;
                                    $canLogWh = $this->canLogWeekendHoliday;
                                @endphp
                                <tr wire:key="entry-{{ $index }}" class="{{ $isWh ? 'is-weekend-row' : '' }}">
                                    <td class="ts-td-date">
                                        @if ($editable)
                                            <input type="date"
                                                   wire:model.blur="entries.{{ $index }}.work_date"
                                                   min="{{ \Carbon\Carbon::parse($monthYear . '-01')->format('Y-m-d') }}"
                                                   max="{{ app(\App\Services\TimesheetRulesService::class)->lastEntryDate(\Carbon\Carbon::parse($monthYear . '-01'))->format('Y-m-d') }}"
                                                   class="ts-cell-input">
                                        @else
                                            {{ \Carbon\Carbon::parse($entry['work_date'])->format('d M Y') }}
                                        @endif
                                    </td>
                                    <td class="ts-td-day">
                                        {{ \Carbon\Carbon::parse($entry['work_date'])->format('D') }}
                                    </td>
                                    <td>
                                        @php
                                            $rowDate = $entry['work_date'] ?? '';
                                            $choices = $editable ? \App\Services\TimesheetPresentation::projectsForDate($projects, $rowDate) : $projects;
                                            $current = $entry['project_id'] ?? null;
                                            $missing = $current && $current !== 'other' && !in_array($current, array_column($choices, 'id'));
                                        @endphp
                                        <select wire:key="project-{{ $index }}-{{ $rowDate }}-{{ implode('-', array_column($choices, 'id')) }}"
                                                wire:model.live="entries.{{ $index }}.project_id"
                                                class="ts-cell-input"
                                                @disabled(! $editable)>
                                            <option value="">Select project</option>
                                            @if ($missing)
                                                <option disabled value="{{ $current }}">
                                                    {{ $this->projectLabel($current) ?: 'Project #'.$current }}{{ $editable ? ' (unavailable)' : '' }}
                                                </option>
                                            @endif
                                            @foreach ($choices as $assigned)
                                                <option value="{{ $assigned['id'] }}">
                                                    {{ $assigned['name'] ?: $assigned['project_code'] }}
                                                </option>
                                            @endforeach
                                            <option value="other">Other (manual task)</option>
                                        </select>
                                        @if (($entry['project_id'] ?? null) === 'other')
                                            <input type="text" wire:model="entries.{{ $index }}.other_project"
                                                   class="ts-cell-input mt-1" aria-label="Project or task name"
                                                   placeholder="Enter project or task name" @disabled(! $editable)>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text"
                                               wire:model="entries.{{ $index }}.task_description"
                                               class="ts-cell-input"
                                               placeholder="What did you work on?"
                                               @disabled(! $editable)>
                                    </td>
                                    <td style="text-align: center;">
                                        <input type="checkbox"
                                               wire:model="entries.{{ $index }}.is_wfh"
                                               class="ts-wfh-check"
                                               title="Worked from home"
                                               @disabled(! $editable || ! ($policy['allow_wfh'] ?? true))>
                                    </td>
                                    {{-- Standard Hours --}}
                                    <td>
                                        @if ($isWh)
                                            <div class="ts-weekend-lock"
                                                 title="Weekends &amp; public holidays are logged in the Weekend / Holiday column (requires manager pre-approval).">
                                                <input type="text"
                                                       value="0.00"
                                                       disabled
                                                       class="ts-cell-input ts-cell-input--hours ts-cell-input--disabled"
                                                       aria-label="Standard hours disabled on weekends and public holidays">
                                                <i class="fa-solid fa-circle-info ts-cell-info" aria-hidden="true"></i>
                                            </div>
                                        @else
                                            <input type="text"
                                                   wire:model.live.debounce.400ms="entries.{{ $index }}.hours_worked"
                                                   class="ts-cell-input ts-cell-input--hours"
                                                   placeholder="0.00"
                                                   @disabled(! $editable)>
                                        @endif
                                    </td>
                                    {{-- Overtime --}}
                                    <td>
                                        @if ($isWh)
                                            <div class="ts-weekend-lock"
                                                 title="Weekends &amp; public holidays are logged in the Weekend / Holiday column (requires manager pre-approval).">
                                                <input type="text"
                                                       value="0.00"
                                                       disabled
                                                       class="ts-cell-input ts-cell-input--hours ts-cell-input--disabled"
                                                       aria-label="Overtime disabled on weekends and public holidays">
                                                <i class="fa-solid fa-circle-info ts-cell-info" aria-hidden="true"></i>
                                            </div>
                                        @else
                                            <input type="text"
                                                   wire:model.live.debounce.400ms="entries.{{ $index }}.overtime_hours"
                                                   class="ts-cell-input ts-cell-input--hours {{ ! $canLogOt ? 'ts-cell-input--disabled' : '' }}"
                                                   placeholder="0.00"
                                                   wire:click="openOvertimeRequest"
                                                   title="{{ ! $canLogOt ? 'Overtime beyond 160h requires manager pre-approval. Click Request Pre-Approval below.' : 'Overtime hours' }}"
                                                   @disabled(! $editable || ! $canLogOt)>
                                        @endif
                                    </td>
                                    {{-- Weekend / Holiday --}}
                                    <td>
                                        @if ($isWh)
                                            <input type="text"
                                                   wire:model.live.debounce.400ms="entries.{{ $index }}.weekend_holiday_hours"
                                                   class="ts-cell-input ts-cell-input--hours {{ ! $canLogWh ? 'ts-cell-input--disabled' : '' }}"
                                                   placeholder="0.00"
                                                   title="{{ ! $canLogWh ? 'Request manager pre-approval before logging weekend or public holiday hours.' : 'Weekend / public holiday hours' }}"
                                                   @disabled(! $editable || ! $canLogWh)>
                                        @else
                                            <div class="ts-weekend-lock"
                                                 title="Only available on weekends and public holidays.">
                                                <input type="text"
                                                       value="0.00"
                                                       disabled
                                                       class="ts-cell-input ts-cell-input--hours ts-cell-input--disabled"
                                                       aria-label="Weekend / holiday hours disabled on regular weekdays">
                                                <i class="fa-solid fa-circle-info ts-cell-info" aria-hidden="true"></i>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="ts-td-total">
                                        {{ self::formatHours((float) str_replace(',', '.', $entry['hours_worked']) + (float) str_replace(',', '.', $entry['overtime_hours']) + (float) str_replace(',', '.', $entry['weekend_holiday_hours'] ?? 0)) }}
                                    </td>
                                    <td>
                                        @if ($editable)
                                            <div class="ts-row-actions">
                                                <button type="button"
                                                        wire:click="duplicateRow({{ $index }})"
                                                        class="ts-row-btn"
                                                        title="Duplicate row">
                                                    <i class="fa-regular fa-copy"></i>
                                                </button>
                                                <button type="button"
                                                        wire:click="deleteRow({{ $index }})"
                                                        class="ts-row-btn ts-row-btn--danger"
                                                        title="Delete row">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </button>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="10" class="ts-empty">
                                    <i class="fa-solid fa-circle-info"></i>
                                    No entries yet. Click <strong>Add Row</strong>, <strong>Fill working days</strong> or try <strong>Fill with AI</strong>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5" scope="row">Total</th>
                            <td class="ts-footer-value">{{ self::formatHours($this->standardHours) }}</td>
                            <td class="ts-footer-value">{{ self::formatHours($this->overtimeHours) }}</td>
                            <td class="ts-footer-value">{{ self::formatHours($this->weekendHolidayHours) }}</td>
                            <td class="ts-footer-value">{{ self::formatHours($this->totalHours) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($editable)
                <div class="ts-toolbar" role="group" aria-label="Timesheet row actions">
                    <button type="button" wire:click="addRow" class="nks-btn nks-btn--outline nks-btn--sm">
                        <i class="fa-solid fa-plus"></i>
                        Add Row
                    </button>

                    <button type="button" wire:click="fillWorkingDays" class="nks-btn nks-btn--outline nks-btn--sm">
                        <i class="fa-solid fa-calendar-check"></i>
                        Fill working days
                    </button>

                    <button type="button" wire:click="addWeekendRow" class="nks-btn nks-btn--outline nks-btn--sm">
                        <i class="fa-solid fa-moon"></i>
                        Add Weekend / Holiday
                    </button>

                    <button type="button" wire:click="openAiFill" class="nks-btn nks-btn--outline nks-btn--sm">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        Fill with AI
                    </button>

                    <button type="button" wire:click="openOvertimeRequest" class="nks-btn nks-btn--outline nks-btn--sm">
                        <i class="fa-solid fa-paper-plane"></i>
                        Request Pre-Approval
                    </button>
                </div>
            @endif

            <div class="ts-bottom">
                <div class="ts-bottom-block">
                    <h3 class="ts-bottom-title">Additional Notes <span>(Optional)</span></h3>
                    <textarea wire:model="notes"
                              class="ts-bottom-textarea"
                              @disabled(! $editable)
                              placeholder="Anything the approver should know about this month"></textarea>
                </div>

                <div class="ts-bottom-block">
                    <h3 class="ts-bottom-title">Actions</h3>

                    <div class="ts-actions">
                        <button type="button" wire:click="openHistory" class="nks-btn nks-btn--outline nks-btn--sm">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            View History
                        </button>

                        <button type="button" wire:click="openPreview" class="nks-btn nks-btn--outline nks-btn--sm">
                            <i class="fa-solid fa-eye"></i>
                            Preview
                        </button>

                        @if ($workflow === 'ps')
                            @if (! $timesheet)
                                <button type="button" wire:click="createTimesheet"
                                        class="nks-btn nks-btn--primary nks-btn--sm nks-btn--block"
                                        wire:loading.attr="disabled" wire:target="createTimesheet">
                                    <i class="fa-solid fa-plus" wire:loading.remove wire:target="createTimesheet"></i>
                                    <span class="nks-btn-spinner" wire:loading wire:target="createTimesheet"></span>
                                    Create Timesheet
                                </button>
                            @else
                                @php $psStatus = $timesheet['status'] ?? 'draft'; @endphp

                                @if ($editable)
                                    <button type="button" wire:click="saveDraft"
                                            class="nks-btn nks-btn--outline nks-btn--sm"
                                            wire:loading.attr="disabled" wire:target="saveDraft,generateTemplate">
                                        <i class="fa-solid fa-floppy-disk" wire:loading.remove wire:target="saveDraft"></i>
                                        <span class="nks-btn-spinner" wire:loading wire:target="saveDraft"></span>
                                        Save Draft
                                    </button>

                                    <button type="button" wire:click="generateTemplate"
                                            class="nks-btn nks-btn--primary nks-btn--sm"
                                            wire:loading.attr="disabled" wire:target="saveDraft,generateTemplate">
                                        <i class="fa-solid fa-file-lines" wire:loading.remove wire:target="generateTemplate"></i>
                                        <span class="nks-btn-spinner" wire:loading wire:target="generateTemplate"></span>
                                        {{ $psStatus === 'template_generated' ? 'Regenerate Template' : 'Generate Template' }}
                                    </button>
                                @endif

                                @if ($psStatus === 'template_generated')
                                    <a href="/api/v1/timesheet/ps/download-template?timesheet_id={{ $timesheet['id'] }}"
                                       class="nks-btn nks-btn--primary nks-btn--sm" target="_blank">
                                        <i class="fa-solid fa-download"></i>
                                        Download
                                    </a>

                                    <div class="ts-upload-row" x-data="nksUploadStatus('signedFile')">
                                        <input type="file" x-ref="uploadInput" x-bind:disabled="uploadInProgress" wire:model="signedFile" accept="application/pdf" class="ts-file-input">
                                        <x-nks.upload-status />
                                        <button type="button" wire:click="uploadSigned"
                                                class="nks-btn nks-btn--outline nks-btn--sm"
                                                wire:loading.attr="disabled" wire:target="uploadSigned,signedFile" x-bind:disabled="uploadBlocked">
                                            <i class="fa-solid fa-cloud-arrow-up" wire:loading.remove wire:target="uploadSigned"></i>
                                            <span class="nks-btn-spinner" wire:loading wire:target="uploadSigned"></span>
                                            Upload Signed
                                        </button>
                                    </div>
                                @endif

                                @if ($psStatus === 'external_signed')
                                    <div class="ts-email-row">
                                        <input type="email" wire:model="clientEmail" class="ts-cell-input"
                                               placeholder="Client manager email">
                                        <button type="button" wire:click="sendToClient"
                                                class="nks-btn nks-btn--primary nks-btn--sm"
                                                wire:loading.attr="disabled" wire:target="sendToClient">
                                            <i class="fa-solid fa-paper-plane" wire:loading.remove wire:target="sendToClient"></i>
                                            <span class="nks-btn-spinner" wire:loading wire:target="sendToClient"></span>
                                            Send
                                        </button>
                                    </div>
                                @endif

                                @if ($psStatus === 'submitted_to_client')
                                    <p class="ts-notice-text">
                                        Sent to {{ $timesheet['client_manager_email'] ?? 'the client' }}
                                        @if (! empty($timesheet['client_emailed_at']))
                                            on {{ \Carbon\Carbon::parse($timesheet['client_emailed_at'])->format('d M Y') }}
                                        @endif
                                        and stored for L2.
                                    </p>
                                @endif

                                @if (in_array($psStatus, ['draft', 'template_generated', 'external_pending'], true) && $psStatus !== 'draft')
                                    <button type="button" wire:click="openRecall"
                                            class="nks-btn nks-btn--outline nks-btn--sm">
                                        <i class="fa-solid fa-rotate-left"></i>
                                        Recall
                                    </button>
                                @endif
                            @endif
                        @else
                            @if ($editable)
                                <button type="button" wire:click="saveDraft"
                                        class="nks-btn nks-btn--outline nks-btn--sm"
                                        wire:loading.attr="disabled" wire:target="saveDraft,submitForApproval">
                                    <i class="fa-solid fa-floppy-disk" wire:loading.remove wire:target="saveDraft"></i>
                                    <span class="nks-btn-spinner" wire:loading wire:target="saveDraft"></span>
                                    Save Draft
                                </button>

                                <button type="button" wire:click="submitForApproval"
                                        class="nks-btn nks-btn--primary nks-btn--sm nks-btn--block"
                                        wire:loading.attr="disabled" wire:target="saveDraft,submitForApproval">
                                    <i class="fa-solid fa-paper-plane" wire:loading.remove wire:target="submitForApproval"></i>
                                    <span class="nks-btn-spinner" wire:loading wire:target="submitForApproval"></span>
                                    Submit for Approval
                                </button>
                            @elseif ($timesheet && in_array($timesheet['status'], ['pending_l1', 'pending_l2'], true))
                                <button type="button" wire:click="openRecall"
                                        class="nks-btn nks-btn--outline nks-btn--sm">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    Recall
                                </button>
                            @endif
                        @endif
                    </div>
                </div>
            </div>

            <div class="ts-preapproval-card">
                <div class="ts-preapproval-head">
                    <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                    <div>
                        <strong>Overtime &amp; Weekend / Holiday Pre-Approval</strong>
                        <span>
                            <strong>{{ $this->arrangementLabel }} </strong>
                            @if ($overtimeAuth)
                                &middot; latest approval by
                                <strong> {{ $overtimeAuth['approved_by']['first_name'] ?? 'Manager' }} {{ $overtimeAuth['approved_by']['last_name'] ?? '' }}</strong>
                                @if (! empty($overtimeAuth['approved_at']))
                                    on  {{ \Carbon\Carbon::parse($overtimeAuth['approved_at'])->format('d M Y') }}
                                @endif
                            @elseif (collect($overtimeHistory)->contains('status', 'pending'))
                                &middot; pre-approval request is pending manager review
                            @elseif (($policy['require_overtime_pre_approval'] ?? true) || ($policy['require_weekend_holiday_pre_approval'] ?? true))
                                &middot; locked until your manager approves extra hours
                            @else
                                &middot; pre-approval not required
                            @endif
                        </span>
                    </div>
                    @if ($editable)
                        <button type="button" wire:click="openOvertimeRequest" class="nks-btn nks-btn--outline nks-btn--sm">
                            <i class="fa-solid fa-paper-plane"></i>
                            Request Pre-Approval
                        </button>
                    @endif
                </div>

                <div class="ts-preapproval-meta">
                    <div>
                        <span>Pre-approved OT</span>
                        <strong>{{ $this->preApprovedOvertime !== null ? self::formatHours($this->preApprovedOvertime) : '0h 00m' }}</strong>
                    </div>
                    <div>
                        <span>OT Logged</span>
                        <strong>{{ self::formatHours($this->overtimeHours) }}</strong>
                    </div>
                    <div>
                        <span>OT Remaining</span>
                        <strong>
                            {{ $this->preApprovedOvertime !== null ? self::formatHours(max(0, $this->preApprovedOvertime - $this->overtimeHours)) : '0h 00m' }}
                        </strong>
                    </div>
                    <div>
                        <span>Pre-approved Weekend / Holiday</span>
                        <strong>{{ $this->preApprovedWeekendHoliday !== null ? self::formatHours($this->preApprovedWeekendHoliday) : '0h 00m' }}</strong>
                    </div>
                    <div>
                        <span>Weekend / Holiday Logged</span>
                        <strong>{{ self::formatHours($this->weekendHolidayHours) }}</strong>
                    </div>
                    <div>
                        <span>Weekend / Holiday Remaining</span>
                        <strong>
                            {{ $this->preApprovedWeekendHoliday !== null ? self::formatHours(max(0, $this->preApprovedWeekendHoliday - $this->weekendHolidayHours)) : '0h 00m' }}
                        </strong>
                    </div>
                    <div>
                        <span>Daily Policy</span>
                        <strong>{{ (float) ($policy['daily_regular_hours'] ?? 8) }}h reg / {{ (float) ($policy['max_hours_per_day'] ?? 24) }}h max</strong>
                    </div>
                    <div>
                        <span>WFH Days</span>
                        <strong>{{ $this->wfhDays }}</strong>
                    </div>
                    @if ($this->regularCap !== null)
                        <div>
                            <span>Manager Regular Cap</span>
                            <strong>{{ self::formatHours($this->regularCap) }}</strong>
                        </div>
                    @endif
                </div>

                @foreach ($overtimeHistory as $decision)
                    @foreach (($decision['approved_dates'] ?? $decision['requested_dates'] ?? []) as $date => $hours)
                        <p class="ts-preapproval-note">
                            {{ \Carbon\Carbon::parse($date)->format('d M') }} · {{ $decision['project']['name'] ?? 'All projects including Other' }}
                            · {{ ucfirst($decision['status']) }} · {{ self::formatHours((float) $hours) }}
                            @if ($decision['status'] === 'approved')
                                @php
                                    $usedHours = $this->usedExtraHours($date, $decision['project_id'] ?? null);
                                @endphp
                                · Used {{ self::formatHours($usedHours) }} · Remaining {{ self::formatHours(max(0, $hours - $usedHours)) }}
                            @endif
                        </p>
                    @endforeach
                    @if (! empty($decision['manager_comment']))
                        <p class="ts-preapproval-note">{{ ucfirst($decision['status']) }} · {{ $decision['manager_comment'] }}</p>
                    @endif
                @endforeach
            </div>

            <div class="ts-notice">
                <i class="fa-solid fa-circle-info"></i>
                <span>
                    @if ($workflow === 'ps')
                        Your timesheet must be signed by the client. Once uploaded, it is emailed to the client manager and stored for the Operational Manager.
                    @else
                        Your manager can finalize your timesheet or send it to the Operational Manager for final approval. Payroll receives the approved copy.
                    @endif
                </span>
            </div>
        </div>
    @endif

    {{-- History modal --}}
    @if ($showHistory)
        <div class="nks-modal-backdrop" wire:click.self="closeHistory" @keydown.escape.window="$wire.closeHistory()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Timesheet History</h3>
                    <button type="button" wire:click="closeHistory" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    @if (count($historyItems) === 0)
                        <div class="ts-empty" style="padding: 40px 16px;">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            No previous timesheets yet.
                        </div>
                    @else
                        <div class="ts-history-list">
                            @foreach ($historyItems as $row)
                                @php
                                    $monthKey = isset($row['month_year'])
                                        ? \Carbon\Carbon::parse($row['month_year'])->format('Y-m-d')
                                        : null;
                                    $isCurrent = $monthKey === \Carbon\Carbon::parse($monthYear)->startOfMonth()->format('Y-m-d');
                                    $total = \App\Services\TimesheetPresentation::summary($row)['total'];
                                @endphp
                                <div class="ts-history-item {{ $isCurrent ? 'is-current' : '' }}">
                                    <div class="ts-history-body">
                                        <strong>{{ $monthKey ? \Carbon\Carbon::parse($monthKey)->format('F Y') : '-' }}</strong>
                                        <span>
                                            {{ self::formatHours($total) }} logged
                                            &middot; {{ ucfirst(str_replace('_', ' ', $row['status'] ?? 'draft')) }}
                                        </span>
                                    </div>
                                    @if ($monthKey && ! $isCurrent)
                                        <button type="button"
                                                wire:click="loadHistoryMonth('{{ $monthKey }}')"
                                                class="nks-btn nks-btn--outline nks-btn--sm">
                                            View
                                        </button>
                                    @else
                                        <span class="nks-badge nks-badge--gold">Current</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeHistory" class="nks-btn nks-btn--outline">Close</button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Preview modal --}}
    @if ($showPreview)
        <div class="nks-modal-backdrop" wire:click.self="closePreview" @keydown.escape.window="$wire.closePreview()">
            <div class="nks-modal nks-modal--lg" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <div>
                        <h3>Timesheet Preview</h3>
                        <span class="nks-modal-sub">
                            {{ \Carbon\Carbon::parse($monthYear)->format('F Y') }}
                            &middot; {{ auth()->user()->full_name }}
                            &middot; {{ auth()->user()->employee_number }}
                        </span>
                    </div>
                    <button type="button" wire:click="closePreview" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="ts-preview">
                        <div class="ts-preview-head">
                            <div><strong>Employee:</strong> {{ auth()->user()->full_name }}</div>
                            <div><strong>Employee no:</strong> {{ auth()->user()->employee_number }}</div>
                            <div><strong>Period:</strong> {{ \Carbon\Carbon::parse($monthYear)->format('F Y') }}</div>
                            <div><strong>Status:</strong> {{ $timesheet ? ucfirst(str_replace('_', ' ', $timesheet['status'])) : 'Draft' }}</div>
                        </div>

                        <table class="ts-preview-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Day</th>
                                    <th>Project / Task</th>
                                    <th>Description</th>
                                    <th>WFH</th>
                                    <th style="text-align: right;">Standard</th>
                                    <th style="text-align: right;">Overtime</th>
                                    <th style="text-align: right;">Weekend / Holiday</th>
                                    <th style="text-align: right;">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->displayRows as $row)
                                    @if ($row['kind'] === 'leave')
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                                            <td>{{ \Carbon\Carbon::parse($row['date'])->format('D') }}</td>
                                            <td colspan="3"><strong>{{ $row['info']['label'] ?? 'On leave' }}</strong></td>
                                            @php
                                                $credit = (float) ($row['info']['standard_hours'] ?? 0);
                                            @endphp
                                            <td class="text-muted" style="text-align: right;">{{ $credit > 0 ? number_format($credit, 2) : '—' }}</td>
                                            <td style="text-align: right;">&mdash;</td>
                                            <td style="text-align: right;">&mdash;</td>
                                            <td class="text-muted" style="text-align: right;">{{ $credit > 0 ? number_format($credit, 2) : '—' }}</td>
                                        </tr>
                                    @elseif ($row['kind'] === 'holiday')
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                                            <td>{{ \Carbon\Carbon::parse($row['date'])->format('D') }}</td>
                                            <td colspan="4"><strong>Public holiday: {{ $row['name'] }}</strong></td>
                                            <td style="text-align: right;">&mdash;</td>
                                            <td style="text-align: right;">&mdash;</td>
                                            <td style="text-align: right;">&mdash;</td>
                                        </tr>
                                    @else
                                        @php
                                            $entry = $entries[$row['index']];
                                            $rowTotal = (float) $entry['hours_worked']
                                                + (float) $entry['overtime_hours']
                                                + (float) ($entry['weekend_holiday_hours'] ?? 0);
                                        @endphp
                                        <tr>
                                            <td>{{ \Carbon\Carbon::parse($entry['work_date'])->format('d M Y') }}</td>
                                            <td>{{ \Carbon\Carbon::parse($entry['work_date'])->format('D') }}</td>
                                            <td>{{ ($entry['project_id'] ?? null) === 'other' ? ($entry['other_project'] ?: 'Other') : ($this->projectLabel($entry['project_id']) ?: '-') }}</td>
                                            <td>{{ $entry['task_description'] ?: '-' }}</td>
                                            <td>{{ ! empty($entry['is_wfh']) ? 'Yes' : '—' }}</td>
                                            <td style="text-align: right;">{{ number_format((float) $entry['hours_worked'], 2) }}</td>
                                            <td style="text-align: right;">{{ number_format((float) $entry['overtime_hours'], 2) }}</td>
                                            <td style="text-align: right;">{{ number_format((float) ($entry['weekend_holiday_hours'] ?? 0), 2) }}</td>
                                            <td style="text-align: right;">
                                                <strong>{{ number_format($rowTotal, 2) }}</strong>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="5" style="font-weight: 700;">Totals</td>
                                    <td style="text-align: right; font-weight: 700;">{{ number_format($this->standardHours, 2) }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ number_format($this->overtimeHours, 2) }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ number_format($this->weekendHolidayHours, 2) }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ number_format($this->totalHours, 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>

                        @if (filled($notes))
                            <div class="ts-preview-notes">
                                <strong>Additional Notes</strong>
                                <p style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $notes }}</p>
                            </div>
                        @endif
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closePreview" class="nks-btn nks-btn--outline">Close</button>
                    <button type="button" onclick="window.print()" class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-print"></i>
                        Print
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- AI Fill modal --}}
    @if ($showAiFill)
        <div class="nks-modal-backdrop" wire:click.self="closeAiFill" @keydown.escape.window="$wire.closeAiFill()">
            <div class="nks-modal nks-modal--lg" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <div>
                        <h3>Fill timesheet with AI</h3>
                        <span class="nks-modal-sub">
                            Describe your month in plain English. The AI drafts entries you can review before applying.
                        </span>
                    </div>
                    <button type="button" wire:click="closeAiFill" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>

                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">What did you work on this month?</label>
                        <textarea wire:model.live="aiPrompt"
                                  class="nks-textarea"
                                  style="min-height: 140px;"
                                  placeholder="Example: I worked on the NKS client portal most days, refactored the billing module and did some UI polish. Two days I was on the internal reporting project building the KPI dashboard."></textarea>
                        <span class="nks-help">
                            The AI sees your assigned projects, your available working days this month, and your leave days. It will not create entries on weekends or leave days.
                        </span>
                    </div>

                    @if (count($aiPreview) > 0)
                        <div class="ts-ai-preview">
                            <div class="ts-ai-preview-head">
                                <strong>{{ count($aiPreview) }} {{ \Illuminate\Support\Str::plural('entry', count($aiPreview)) }} ready</strong>
                                <span>Review below, then click Apply</span>
                            </div>
                            <div class="ts-ai-preview-list">
                                @foreach ($aiPreview as $row)
                                    <div class="ts-ai-preview-row">
                                        <span class="ts-ai-date">{{ \Carbon\Carbon::parse($row['work_date'])->format('d M') }}</span>
                                        <span class="ts-ai-desc">{{ $row['task_description'] }}</span>
                                        <span class="ts-ai-hours">{{ $row['hours_worked'] }}h</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeAiFill" class="nks-btn nks-btn--outline">
                        Cancel
                    </button>
                    <button type="button"
                            wire:click="generateWithAi"
                            wire:loading.attr="disabled"
                            wire:target="generateWithAi"
                            class="nks-btn nks-btn--outline">
                        <i class="fa-solid fa-wand-magic-sparkles" wire:loading.remove wire:target="generateWithAi"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="generateWithAi"></span>
                        {{ count($aiPreview) > 0 ? 'Regenerate' : 'Generate' }}
                    </button>
                    @if (count($aiPreview) > 0)
                        <button type="button" wire:click="applyAiPreview" class="nks-btn nks-btn--primary">
                            <i class="fa-solid fa-check"></i>
                            Apply {{ count($aiPreview) }} {{ \Illuminate\Support\Str::plural('entry', count($aiPreview)) }}
                        </button>
                    @endif
                </footer>
            </div>
        </div>
    @endif

    {{-- Recall confirmation modal --}}
    @if ($showRecall)
        <div class="nks-modal-backdrop" wire:click.self="closeRecall" @keydown.escape.window="$wire.closeRecall()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Recall timesheet?</h3>
                    <button type="button" wire:click="closeRecall" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    @if ($workflow === 'ps')
                        <p style="font-size: 13px; line-height: 1.55;">
                            Recalling this timesheet moves it back to <strong>Draft</strong> so you can edit it.
                            Any generated client template and uploaded signed PDF will be cleared.
                        </p>
                    @else
                        <p style="font-size: 13px; line-height: 1.55;">
                            Recalling this timesheet moves it back to <strong>Draft</strong>.
                            Your approver will no longer see it in their queue until you submit it again.
                        </p>
                    @endif
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeRecall" class="nks-btn nks-btn--outline">Keep submitted</button>
                    <button type="button" wire:click="confirmRecall" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="confirmRecall">
                        <i class="fa-solid fa-rotate-left" wire:loading.remove wire:target="confirmRecall"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="confirmRecall"></span>
                        Yes, recall timesheet
                    </button>
                </footer>
            </div>
        </div>
    @endif

    {{-- Pre-approval request modal --}}
    @if ($showOvertimeRequest)
        <div class="nks-modal-backdrop" wire:click.self="closeOvertimeRequest" @keydown.escape.window="$wire.closeOvertimeRequest()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Request pre-approval</h3>
                    <button type="button" wire:click="closeOvertimeRequest" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <p style="font-size: 12px; color: var(--nks-muted); margin-bottom: 14px;">
                        Overtime for {{ \Carbon\Carbon::parse($monthYear)->format('F Y') }} requires your manager’s approval before you can log overtime hours.
                    </p>
                    @include('livewire.shared.overtime-dates', [
                        'dateOptions' => $this->overtimeDateOptions($monthYear, (int) auth()->id()),
                        'requestProjects' => $projects,
                    ])
                    <div class="nks-field">
                        <label class="nks-label">Reason <span class="nks-required">*</span></label>
                        <textarea wire:model="overtimeForm.reason" class="nks-textarea"
                                  placeholder="Example: Weekend deployment support and evening production incident calls."></textarea>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeOvertimeRequest" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitOvertimeRequest" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitOvertimeRequest">
                        <i class="fa-solid fa-paper-plane" wire:loading.remove wire:target="submitOvertimeRequest"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitOvertimeRequest"></span>
                        Send request
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>
