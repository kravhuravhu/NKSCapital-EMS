<?php

namespace App\Livewire\Employee;

use App\Services\TimesheetLeaveService;
use App\Services\TimesheetPresentation;
use App\Services\TimesheetRulesService;
use App\Services\WorkingDayService;
use App\Support\Api;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Livewire\Concerns\HasFlashMessages;

class Timesheet extends Component
{
    use WithFileUploads;
    use HasFlashMessages;
    use \App\Livewire\Concerns\SelectOvertimeDates;

    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public string $monthYear = '';
    public string $notes = '';
    public string $workflow = 'pr';

    public ?array $timesheet = null;
    public array $entries = [];
    #[\Livewire\Attributes\Locked]
    public array $projects = [];
    public array $leaveBalances = [];
    public array $leaveDays = [];
    public array $leaveSnapshot = [];

    public array $historyItems = [];
    public bool $showHistory = false;
    public bool $showPreview = false;

    public bool $showAiFill = false;
    public string $aiPrompt = '';
    public bool $aiGenerating = false;
    public array $aiPreview = [];

    public $signedFile = null;
    public string $clientEmail = '';

    public array $policy = [];
    public ?array $overtimeAuth = null;
    public array $overtimeHistory = [];

    public bool $showRecall = false;

    public bool $showOvertimeRequest = false;
    public array $overtimeForm = [];

    public function mount(): void
    {
        // monthYear is always 'Y-m' so it binds to <input type="month">
        $this->monthYear = $this->monthYear ?: now()->format('Y-m');
        // load() fires from wire:init so the overlay can render during
        // the initial API round-trip. mount() only seeds defaults.
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        $user = auth()->user();
        $this->workflow = $user->employee_type === 'ps' ? 'ps' : 'pr';

        $this->loadProjects();
        $this->loadLeaveBalances();
        $this->loadLeaveDays();
        $this->loadTimesheet();
        $this->loadOvertimeAndPolicy();

        $this->loading = false;
    }

    public function openRecall(): void
    {
        $this->error = null;
        $this->showRecall = true;
    }

    public function closeRecall(): void
    {
        $this->showRecall = false;
    }

    public function confirmRecall(): void
    {
        $this->closeRecall();
        $this->recallTimesheet();
    }

    public function openOvertimeRequest(): void
    {
        $this->error = null;
        $this->overtimeForm = [
            'reason' => '',
        ];
        $this->showOvertimeRequest = true;
        $this->setOvertimeDates();
        $this->addOvertimeDate();
    }

    public function closeOvertimeRequest(): void
    {
        $this->showOvertimeRequest = false;
    }

    public function submitOvertimeRequest(): void
    {
        $this->error = null;

        if (strlen(trim($this->overtimeForm['reason'] ?? '')) < 5) {
            $this->error = 'Provide a short reason for your overtime request.';
            return;
        }

        $response = Api::post('/timesheet/overtime/request', [
            'month_year' => $this->monthStart()->format('Y-m-d'),
            'dates' => $this->overtimeDates,
            'reason' => $this->overtimeForm['reason'],
        ]);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to submit overtime request.');
            return;
        }

        $this->closeOvertimeRequest();
        $this->loadOvertimeAndPolicy();
        $this->flash = 'Pre-approval request sent to your manager.';
    }

    protected function loadProjects(): void
    {
        $response = Api::get('/project/list/assigned');
        $rows = $response['ok'] ? ($response['data']['assigned_projects'] ?? []) : [];

        if (empty($rows) && auth()->user()->employee_type === 'ps' && auth()->user()->client_id) {
            $clientProjects = Api::get('/project/list', ['client_id' => auth()->user()->client_id, 'per_page' => 100]);
            $rows = $clientProjects['ok'] ? ($clientProjects['data']['data'] ?? []) : [];
        }

        $this->projects = collect($rows)
            ->filter(fn ($p) => ! empty($p['id']) && ! in_array($p['status'] ?? 'active', ['on_hold', 'archived'], true))
            ->map(fn ($p) => [
                'id' => $p['id'],
                'name' => $p['name'] ?? '',
                'project_code' => $p['project_code'] ?? '',
                'status' => $p['status'] ?? null,
                'start_date' => substr((string) ($p['start_date'] ?? ''), 0, 10),
                'end_date' => substr((string) ($p['end_date'] ?? ''), 0, 10),
                'assigned_date' => $p['my_engagement']['assigned_date'] ?? null,
                'assigned_until' => $p['my_engagement']['end_date'] ?? null,
            ])->values()->all();
    }

    protected function loadLeaveBalances(): void
    {
        $response = Api::get('/leave/balance');

        if ($response['ok']) {
            $this->leaveBalances = $response['data']['balances'] ?? [];
        }
    }

    protected function monthStart(): Carbon
    {
        return Carbon::parse(substr($this->monthYear, 0, 7) . '-01')->startOfDay();
    }

    protected function loadLeaveDays(): void
    {
        $response = Api::get('/leave/my-days', [
            'from' => $this->monthStart()->format('Y-m-d'),
            'to' => $this->monthStart()->endOfMonth()->format('Y-m-d'),
        ]);

        if (! $response['ok']) {
            $this->leaveDays = [];
            return;
        }

        $map = [];
        foreach ($response['data']['days'] ?? [] as $day) {
            $type = $day['leave_type'] ?? 'leave';
            $pending = (bool) ($day['is_pending_proof'] ?? false);
            $unpaid = (bool) ($day['is_unpaid_conversion'] ?? false);

            $map[$day['date']] = [
                'leave_type' => $type,
                'is_pending_proof' => $pending,
                'standard_hours' => (float) ($day['standard_hours'] ?? 0),
                'is_unpaid_conversion' => $unpaid,
                'label' => TimesheetLeaveService::label($type, $pending, $unpaid),
            ];
        }

        $this->leaveDays = $map;
    }

    protected function loadTimesheet(): void
    {
        $month = $this->monthStart()->format('Y-m');

        $path = $this->workflow === 'ps' ? '/timesheet/ps/history' : '/timesheet/pr/history';
        $response = Api::get($path);

        $loaded = [];
        $this->timesheet = null;
        $this->leaveSnapshot = [];

        if ($response['ok']) {
            $items = $response['data']['data'] ?? $response['data'] ?? [];

            $current = collect($items)->first(function ($row) use ($month) {
                return isset($row['month_year'])
                    && Carbon::parse($row['month_year'])->format('Y-m') === $month;
            });

            if ($current) {
                $this->timesheet = $current;
                $this->notes = $current['notes'] ?? '';

                $detailPath = ($this->workflow === 'ps' ? '/timesheet/ps/' : '/timesheet/pr/') . $current['id'];
                $details = Api::get($detailPath);

                if ($details['ok']) {
                    $rows = collect($details['data']['timesheet']['details'] ?? []);

                    $this->notes = $details['data']['timesheet']['notes'] ?? $this->notes;

                    $this->leaveSnapshot = $rows
                        ->filter(fn ($d) => ($d['entry_type'] ?? 'work') === 'leave')
                        ->mapWithKeys(fn ($d) => [substr($d['work_date'], 0, 10) => [
                            'leave_type' => $d['leave_type'] ?? 'leave',
                            'label' => $d['task_description'] ?: 'On leave',
                            'standard_hours' => (float) ($d['hours_worked'] ?? 0),
                        ]])
                        ->all();

                    // Regular, overtime and weekend/holiday rows of the same day/project/task become one UI row
                    $loaded = $rows
                        ->filter(fn ($d) => ($d['entry_type'] ?? 'work') === 'work')
                        ->groupBy(fn ($d) => substr($d['work_date'], 0, 10) . '|' . ($d['project_id'] ?? '') . '|' . (int) ($d['is_wfh'] ?? false) . '|' . ($d['task_description'] ?? ''))
                        ->map(function ($group) {
                            $first = $group->first();
                            $cat = fn ($d) => $d['hour_category'] ?? ((bool) ($d['is_overtime'] ?? false) ? 'overtime' : 'standard');

                            $standard = $group->filter(fn ($d) => $cat($d) === 'standard')
                                ->sum(fn ($d) => (float) $d['hours_worked']);
                            $overtime = $group->filter(fn ($d) => $cat($d) === 'overtime')
                                ->sum(fn ($d) => (float) $d['hours_worked']);
                            $weekendHoliday = $group->filter(fn ($d) => $cat($d) === 'weekend_holiday')
                                ->sum(fn ($d) => (float) $d['hours_worked']);

                            return [
                                'work_date' => substr($first['work_date'], 0, 10),
                                'project_id' => $first['project_id'],
                                'other_project' => '',
                                'task_description' => $first['task_description'] ?? '',
                                'hours_worked' => number_format($standard, 2, '.', ''),
                                'overtime_hours' => number_format($overtime, 2, '.', ''),
                                'weekend_holiday_hours' => number_format($weekendHoliday, 2, '.', ''),
                                'is_wfh' => (bool) ($first['is_wfh'] ?? false),
                            ];
                        })
                        ->map(function ($entry) {
                            if ($entry['project_id'] === null && preg_match('/^Other — (.*?)\s+\|\s+(.*)$/s', $entry['task_description'], $matches)) {
                                $entry['other_project'] = $matches[1];
                                $entry['task_description'] = $matches[2];
                            } elseif ($entry['project_id'] === null && str_starts_with($entry['task_description'], 'Other — ')) {
                                $entry['other_project'] = substr($entry['task_description'], strlen('Other — '));
                                $entry['task_description'] = '';
                            }

                            if ($entry['project_id'] === null && $entry['other_project'] !== '') {
                                $entry['project_id'] = 'other';
                            }

                            return $entry;
                        })
                        ->values()
                        ->all();
                }
            }
        }

        usort($loaded, fn ($a, $b) => strcmp($a['work_date'], $b['work_date']));

        $this->entries = $loaded;
        // A guard can read these computed values before submit or recall changes status.
        unset($this->isEditable, $this->deadlineInfo);
    }

    protected function loadOvertimeAndPolicy(): void
    {
        $response = Api::get('/timesheet/overtime/my', [
            'month_year' => $this->monthStart()->format('Y-m-d'),
        ]);

        if ($response['ok']) {
            $this->policy = $response['data']['policy'] ?? [];
            $this->overtimeAuth = $response['data']['active_authorization'] ?? null;
            $this->overtimeHistory = $response['data']['records'] ?? [];
        }
    }

    public function updatedMonthYear(): void
    {
        $this->monthYear = substr($this->monthYear, 0, 7);
        $this->notes = '';
        $this->flash = null;
        $this->overtimeAuth = null;
        $this->overtimeHistory = [];
        $this->showOvertimeRequest = false;
        $this->overtimeForm = [];
        unset($this->submissionDeadline);
        $this->error = null;
        $this->loadProjects();
        $this->loadLeaveDays();
        $this->loadTimesheet();
        $this->loadOvertimeAndPolicy();
    }

    public function updatedEntries($value, $key): void
    {
        if (! str_ends_with((string) $key, 'work_date')) {
            return;
        }

        $index = (int) explode('.', (string) $key)[0];
        $date = (string) $value;

        $valid = $date !== '' && Carbon::parse($date)->isSameMonth($this->monthStart());

        if (! $valid) {
            $this->error = 'Dates must stay inside ' . $this->monthStart()->format('F Y') . '.';
        } elseif ($this->isLeaveDay($date)) {
            $this->error = Carbon::parse($date)->format('d M Y') . ' is a leave day and is recorded automatically.';
            $valid = false;
        }

        if (! $valid) {
            $date = $this->entries[$index]['work_date'] = $this->nextWorkingDate($index) ?? '';
        }

        $selected = $this->entries[$index]['project_id'] ?? null;
        $choice = TimesheetPresentation::selectionForDate($this->projects, $date, $selected);
        if ($choice !== $selected) {
            $this->entries[$index]['project_id'] = $choice;
            $this->entries[$index]['other_project'] = '';
            if ($valid) {
                $this->error = $choice === 'other'
                    ? 'No assigned project covers this date. Enter a manual task or change the date.'
                    : 'Your previous project is unavailable on this date. Select a project or choose Other.';
            }
        }
        if (!$valid) {
            return;
        }

        // Weekends & public holidays use the Weekend/Holiday column only.
        // Normal weekdays use Standard + Overtime only.
        if ($this->isWeekendOrHoliday($date)) {
            $this->entries[$index]['hours_worked'] = '0.00';
            $this->entries[$index]['overtime_hours'] = '0.00';
        } else {
            $this->entries[$index]['weekend_holiday_hours'] = '0.00';
        }
    }

    public function isLeaveDay(string $date): bool
    {
        return isset($this->leaveDays[$date]);
    }

    public function isWeekendOrHoliday(?string $date): bool
    {
        if (empty($date)) {
            return false;
        }

        $d = Carbon::parse($date);

        return $d->isWeekend() || app(WorkingDayService::class)->isHoliday($d);
    }

    public function getIsEditableProperty(): bool
    {
        if (! $this->timesheet) {
            return true;
        }

        // PS: editable until the signed copy is uploaded (editing resets a generated template)
        if ($this->workflow === 'ps') {
            return in_array($this->timesheet['status'] ?? 'draft', ['draft', 'template_generated'], true);
        }

        return in_array($this->timesheet['status'] ?? 'draft', ['draft', 'rejected'], true);
    }

    /**
     * Leave shown on the sheet. Editable sheets use the live leave calendar;
     * submitted sheets show the snapshot stored on the timesheet itself.
     */
    public function getLeaveDaysInMonthProperty(): array
    {
        if ($this->timesheet && ! $this->isEditable) {
            $days = $this->leaveSnapshot;
        } else {
            $start = $this->monthStart();
            $end = $this->monthStart()->endOfMonth();
            $days = [];

            foreach ($this->leaveDays as $date => $info) {
                $d = Carbon::parse($date);
                if ($d->lt($start) || $d->gt($end) || $d->isWeekend()) continue;
                $days[$date] = $info;
            }
        }

        ksort($days);

        return $days;
    }

    /** Work rows and leave rows interleaved by date for the table. */
    public function getDisplayRowsProperty(): array
    {
        $rows = [];

        foreach ($this->entries as $index => $entry) {
            $rows[] = ['kind' => 'work', 'date' => $entry['work_date'], 'index' => $index];
        }

        foreach ($this->leaveDaysInMonth as $date => $info) {
            $rows[] = ['kind' => 'leave', 'date' => $date, 'info' => $info];
        }

        foreach ($this->holidaysInMonth as $date => $name) {
            $rows[] = ['kind' => 'holiday', 'date' => $date, 'name' => $name];
        }

        $order = ['holiday' => 0, 'leave' => 1, 'work' => 2];
        usort($rows, fn ($a, $b) => strcmp($a['date'], $b['date']) ?: $order[$a['kind']] <=> $order[$b['kind']]);

        return $rows;
    }

    /** Weekday public holidays this month, listed on the sheet instead of silently skipped. */
    public function getHolidaysInMonthProperty(): array
    {
        return app(WorkingDayService::class)->weekdayHolidaysBetween($this->monthStart(), $this->monthStart()->endOfMonth());
    }

    public function getLeaveDayGroupsProperty(): array
    {
        $groups = [];
        $current = null;

        foreach ($this->leaveDaysInMonth as $date => $info) {
            $type = $info['leave_type'];
            $day = Carbon::parse($date);

            if ($current && $current['type'] === $type && $this->nextWeekday($current['end'])->equalTo($day)) {
                $current['end'] = $day;
                continue;
            }

            if ($current) $groups[] = $current;
            $current = ['type' => $type, 'start' => $day, 'end' => $day];
        }

        if ($current) $groups[] = $current;

        return array_map(fn ($g) => [
            'type' => $g['type'],
            'start' => $g['start']->format('d M'),
            'end' => $g['end']->format('d M'),
            'same_day' => $g['start']->equalTo($g['end']),
        ], $groups);
    }

    protected function nextWeekday(Carbon $date): Carbon
    {
        $next = $date->copy()->addDay();
        while ($next->isWeekend()) $next->addDay();

        return $next;
    }

    public function projectLabel($projectId): string
    {
        if ((string) $projectId === 'other') {
            return 'Other';
        }

        foreach ($this->projects as $row) {
            if ((string) ($row['id'] ?? '') === (string) $projectId) {
                return $row['name'] ?: ($row['project_code'] ?? '');
            }
        }

        return '';
    }

    protected function isWorkable(Carbon $date): bool
    {
        // A working day: no weekend, no public holiday, no approved leave
        return app(WorkingDayService::class)->isWorkingDay($date) && ! $this->isLeaveDay($date->format('Y-m-d'));
    }

    protected function guardEditable(): bool
    {
        if ($this->getIsEditableProperty()) {
            return true;
        }

        $this->error = 'This timesheet is locked. Recall it first if you need to change it.';

        return false;
    }

    public function addRow(): void
    {
        if (! $this->guardEditable()) return;

        $next = $this->nextWorkingDate();

        if ($next === null) {
            $this->error = 'No free working days left to log (weekends, holidays, leave days and future dates are excluded).';
            return;
        }

        $this->entries[] = $this->blankEntry($next);
    }

    protected function blankEntry(string $date, array $overrides = []): array
    {
        return array_merge([
            'work_date' => $date,
            'project_id' => \App\Services\TimesheetPresentation::projectForDate($this->projects, $date),
            'other_project' => '',
            'task_description' => '',
            'hours_worked' => '8.00',
            'overtime_hours' => '0.00',
            'weekend_holiday_hours' => '0.00',
            'is_wfh' => false,
        ], $overrides);
    }

    /** One 8h row for every working day up to today that has no row yet. */
    public function fillWorkingDays(): void
    {
        if (! $this->guardEditable()) return;

        $used = collect($this->entries)->pluck('work_date')->all();
        $cursor = $this->monthStart();
        $end = app(TimesheetRulesService::class)->lastEntryDate($this->monthStart());
        $added = 0;

        while ($cursor->lte($end)) {
            $date = $cursor->format('Y-m-d');

            if ($this->isWorkable($cursor) && ! in_array($date, $used, true)) {
                $this->entries[] = $this->blankEntry($date);
                $added++;
            }

            $cursor->addDay();
        }

        usort($this->entries, fn ($a, $b) => strcmp($a['work_date'], $b['work_date']));
        $this->entries = array_values($this->entries);

        if ($added === 0) {
            $this->error = 'Every working day up to today already has a row.';
            return;
        }

        $this->flash = "{$added} working " . ($added === 1 ? 'day' : 'days') . ' added. Leave days are listed automatically. Review the project and hours, then save.';
    }

    public function duplicateRow(int $index): void
    {
        if (! $this->guardEditable() || ! isset($this->entries[$index])) return;

        $copy = $this->entries[$index];
        $copy['work_date'] = $this->nextWorkingDate() ?? $copy['work_date'];
        $this->entries[] = $copy;
    }

    public function deleteRow(int $index): void
    {
        if (! $this->guardEditable() || ! isset($this->entries[$index])) return;

        unset($this->entries[$index]);
        $this->entries = array_values($this->entries);
    }

    /**
     * Next date that is a working day (not a weekend, not leave). Prefers dates
     * after the latest row, then falls back to any unused working day.
     */
    protected function nextWorkingDate(?int $exclude = null): ?string
    {
        $start = $this->monthStart();
        $end = $this->monthStart()->endOfMonth();

        $used = collect($this->entries)
            ->reject(fn ($e, $i) => $i === $exclude)
            ->pluck('work_date')
            ->filter()
            ->all();

        $limit = app(TimesheetRulesService::class)->lastEntryDate($this->monthStart());
        $end = $end->min($limit);

        $latest = $used ? max($used) : null;
        $cursor = $latest ? Carbon::parse($latest)->addDay() : $start->copy();

        while ($cursor->lte($end)) {
            if ($this->isWorkable($cursor)) return $cursor->format('Y-m-d');
            $cursor->addDay();
        }

        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            if ($this->isWorkable($cursor) && ! in_array($cursor->format('Y-m-d'), $used, true)) {
                return $cursor->format('Y-m-d');
            }
            $cursor->addDay();
        }

        return null;
    }

    protected function hours($value): float
    {
        return (float) str_replace(',', '.', (string) $value);
    }

    public function usedExtraHours(string $date, ?int $project): float
    {
        return collect($this->entries)->where('work_date', $date)
            ->when($project, fn ($rows) => $rows->where('project_id', $project))
            ->sum(fn ($entry) => $this->hours($entry['overtime_hours'] ?? 0)
                + $this->hours($entry['weekend_holiday_hours'] ?? 0));
    }

    public function getStandardHoursProperty(): float
    {
        return collect($this->entries)->sum(fn ($e) => $this->hours($e['hours_worked']))
            + collect($this->leaveDaysInMonth)->sum('standard_hours');
    }

    public function getOvertimeHoursProperty(): float
    {
        return collect($this->entries)->sum(fn ($e) => $this->hours($e['overtime_hours']));
    }

    public function getWeekendHolidayHoursProperty(): float
    {
        return collect($this->entries)->sum(fn ($e) => $this->hours($e['weekend_holiday_hours'] ?? 0));
    }

    public function getTotalHoursProperty(): float
    {
        return $this->standardHours + $this->overtimeHours + $this->weekendHolidayHours;
    }

    public function getLeaveTakenProperty(): float
    {
        return count($this->leaveDaysInMonth);
    }

    /**
     * The progress target excludes the part of leave that is not credited
     * in the standard-hours total.
     * General Independent Contractor: no fixed target (returns null).
     */
    public function getTargetHoursProperty(): ?float
    {
        $fixed = $this->policy['fixed_monthly_hours'] ?? null;

        if ($fixed === null || ($this->policy['arrangement'] ?? 'permanent') === 'general_contractor') {
            return null;
        }

        $dailyRegular = (float) ($this->policy['daily_regular_hours'] ?? 8);
        $leaveDays = count($this->leaveDaysInMonth);

        $credits = (float) collect($this->leaveDaysInMonth)->sum('standard_hours');

        return max(0.0, (float) $fixed - max(0.0, ($leaveDays * $dailyRegular) - $credits));
    }

    /** Label shown to the user: the fixed 160h reference, or null for general contractors. */
    public function getTargetHoursLabelProperty(): ?string
    {
        $fixed = $this->policy['fixed_monthly_hours'] ?? null;

        if ($fixed === null || ($this->policy['arrangement'] ?? 'permanent') === 'general_contractor') {
            return null;
        }

        return number_format((float) $fixed, 0) . 'h';
    }

    public function getArrangementLabelProperty(): string
    {
        return match ($this->policy['arrangement'] ?? 'permanent') {
            'permanent' => 'Permanent Employee',
            'client_contractor_160' => 'Client Contractor (160h)',
            'general_contractor' => 'General Independent Contractor',
            default => ucfirst(str_replace('_', ' ', $this->policy['arrangement'] ?? 'Unknown')),
        };
    }

    public function getProgressPercentProperty(): int
    {
        $target = $this->targetHours;

        if ($target === null || $target <= 0) {
            return 0;
        }

        return min(100, (int) round(($this->totalHours / $target) * 100));
    }

    public function getWorkingDaysCompletedProperty(): int
    {
        return collect($this->entries)
            ->filter(fn ($e) => $this->hours($e['hours_worked'])
                + $this->hours($e['overtime_hours'])
                + $this->hours($e['weekend_holiday_hours'] ?? 0) > 0)
            ->unique('work_date')
            ->count();
    }

    public function getWorkingDaysTargetProperty(): int
    {
        $start = $this->monthStart();
        $end = $this->monthStart()->endOfMonth();
        $leave = $this->leaveDaysInMonth;
        $count = 0;

        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (app(WorkingDayService::class)->isWorkingDay($d) && ! isset($leave[$d->format('Y-m-d')])) $count++;
        }

        return $count;
    }

    /** Rows the API receives. Blank rows are dropped server-side too. */
    protected function payloadEntries(): array
    {
        return collect($this->entries)->map(fn ($e) => [
            'work_date' => $e['work_date'],
            'project_id' => ($e['project_id'] ?? '') === 'other' ? null : ($e['project_id'] ?? null),
            'task_description' => ($e['project_id'] ?? '') === 'other'
                ? 'Other — ' . trim($e['other_project'] ?? '') . (trim($e['task_description'] ?? '') !== '' ? ' | ' . trim($e['task_description']) : '')
                : ($e['task_description'] ?? ''),
            'hours_worked' => $this->hours($e['hours_worked']),
            'overtime_hours' => $this->hours($e['overtime_hours']),
            'weekend_holiday_hours' => $this->hours($e['weekend_holiday_hours'] ?? 0),
            'is_wfh' => (bool) ($e['is_wfh'] ?? false),
        ])->values()->all();
    }

    /** What the API would refuse for dates and daily totals, said before the round trip. */
    protected function checkDaysLocally(): bool
    {
        $rules = app(TimesheetRulesService::class);
        $limit = $rules->lastEntryDate($this->monthStart());

        $cap = (float) ($this->policy['max_hours_per_day'] ?? 24);
        $dailyRegular = (float) ($this->policy['daily_regular_hours'] ?? 8);
        $requireOtApproval = (bool) ($this->policy['require_overtime_pre_approval'] ?? true);
        $approvedOt = (float) ($this->preApprovedOvertime ?? 0);
        $requireWhApproval = (bool) ($this->policy['require_weekend_holiday_pre_approval'] ?? true);
        $approvedWh = (float) ($this->preApprovedWeekendHoliday ?? 0);

        $perDay = [];
        $totalOvertime = 0.0;
        $totalWeekendHoliday = 0.0;

        foreach ($this->entries as $entry) {
            $standard = $this->hours($entry['hours_worked']);
            $overtime = $this->hours($entry['overtime_hours']);
            $weekendHoliday = $this->hours($entry['weekend_holiday_hours'] ?? 0);
            $dayTotal = $standard + $overtime + $weekendHoliday;

            if ($dayTotal <= 0) {
                continue;
            }

            $date = $entry['work_date'];
            $day = Carbon::parse($date);

            if ($day->copy()->startOfDay()->gt($limit)) {
                $this->error = $day->format('d M Y') . ' is in the future. Log hours once the work is done.';
                return false;
            }

            $isWh = $this->isWeekendOrHoliday($date);

            if (! isset($perDay[$date])) {
                $perDay[$date] = [
                    'total' => 0.0,
                    'standard' => 0.0,
                    'overtime' => 0.0,
                    'weekend_holiday' => 0.0,
                    'is_wh' => $isWh,
                ];
            }

            $perDay[$date]['total'] += $dayTotal;
            $perDay[$date]['standard'] += $standard;
            $perDay[$date]['overtime'] += $overtime;
            $perDay[$date]['weekend_holiday'] += $weekendHoliday;
            $totalOvertime += $overtime;
            $totalWeekendHoliday += $weekendHoliday;
        }

        foreach ($perDay as $date => $info) {
            $label = Carbon::parse($date)->format('d M Y');

            if ($info['total'] > $cap) {
                $this->error = "{$label} has {$info['total']} hours across your rows. The most you can log in a day is {$cap}.";
                return false;
            }

            if ($info['is_wh']) {
                if ($info['standard'] > 0 || $info['overtime'] > 0) {
                    $this->error = "{$label} is a weekend or public holiday — log those hours in the Weekend / Holiday column.";
                    return false;
                }
            } else {
                if ($info['weekend_holiday'] > 0) {
                    $this->error = "{$label} is a regular weekday — use Standard Hours or Overtime instead of Weekend / Holiday.";
                    return false;
                }

                if ($info['standard'] > $dailyRegular) {
                    $this->error = "{$label}: standard hours cannot exceed {$dailyRegular} in a working day.";
                    return false;
                }
            }
        }

        if ($requireOtApproval && $totalOvertime > 0) {
            if ($approvedOt <= 0) {
                $this->error = 'You have overtime hours but no pre-approval for this month. Request manager pre-approval first.';
                return false;
            }

            if ($totalOvertime > $approvedOt) {
                $this->error = "This month has {$totalOvertime} overtime hours but only {$approvedOt} were pre-approved. Request more before saving.";
                return false;
            }
        }

        if ($requireWhApproval && $totalWeekendHoliday > 0) {
            if ($approvedWh <= 0) {
                $this->error = 'You have weekend / public holiday hours but no pre-approval for this month. Request manager pre-approval first.';
                return false;
            }

            if ($totalWeekendHoliday > $approvedWh) {
                $this->error = "This month has {$totalWeekendHoliday} weekend / public holiday hours but only {$approvedWh} were pre-approved. Request more before saving.";
                return false;
            }
        }

        return true;
    }

    /**
     * Catch what the backend would reject, with messages that name the row.
     * Enforces per-row content rules: leave days, project, minimum hours.
     */
    protected function validateLocally(): bool
    {
        if (! $this->checkDaysLocally()) {
            return false;
        }

        // Recheck assignments on save and submission, including drafts left open.
        $this->loadProjects();
        foreach ($this->entries as $entry) {
            $standard = $this->hours($entry['hours_worked']);
            $overtime = $this->hours($entry['overtime_hours']);
            $weekendHoliday = $this->hours($entry['weekend_holiday_hours'] ?? 0);
            $total = $standard + $overtime + $weekendHoliday;

            if ($total <= 0) {
                continue;
            }

            $label = Carbon::parse($entry['work_date'])->format('d M Y');

            if ($this->isLeaveDay($entry['work_date'])) {
                $this->error = "{$label} is a leave day. Clear the hours on that row.";
                return false;
            }

            if (($entry['project_id'] ?? '') === 'other' && trim($entry['other_project'] ?? '') === '') {
                $this->error = "Enter the project or task name for {$label}.";
                return false;
            }

            if (($entry['project_id'] ?? '') === 'other' && str_contains($entry['other_project'] ?? '', '|')) {
                $this->error = "The project or task name for {$label} cannot contain a vertical bar.";
                return false;
            }

            $project = $entry['project_id'] ?? null;
            if (TimesheetPresentation::selectionForDate($this->projects, $entry['work_date'], $project) !== $project) {
                $this->error = "Project unavailable on {$label}. Select an eligible project or choose Other.";
                return false;
            }

            if (empty($entry['project_id'])) {
                $this->error = "Select a project for {$label}.";
                return false;
            }

            if ($standard > 0 && $standard < 0.5) {
                $this->error = "Hours on {$label} must be at least 0.5.";
                return false;
            }
        }

        return true;
    }

    public function getSubmissionDeadlineProperty(): Carbon
    {
        return app(TimesheetRulesService::class)->deadline($this->monthStart());
    }

    /** Deadline banner: when the sheet is due, or how late it is. Null once the sheet is with approvers. */
    public function getDeadlineInfoProperty(): ?array
    {
        if ($this->timesheet && ! in_array($this->timesheet['status'] ?? 'draft', ['draft', 'rejected', 'template_generated'], true)) {
            return null;
        }

        $deadline = $this->submissionDeadline;
        $days = (int) now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false);

        if ($this->monthStart()->gt(now()->startOfMonth())) {
            return null;
        }

        return [
            'date' => $deadline->format('d M Y'),
            'days' => $days,
            'late' => $days < 0,
            'closed' => app(TimesheetRulesService::class)->closedReason($this->monthStart()),
        ];
    }

    protected function hasAnythingToSave(): bool
    {
        return collect($this->entries)->contains(fn ($e) => $this->hours($e['hours_worked'])
                + $this->hours($e['overtime_hours'])
                + $this->hours($e['weekend_holiday_hours'] ?? 0) > 0)
            || count($this->leaveDaysInMonth) > 0;
    }

    protected function failWith(array $response, string $fallback): void
    {
        $this->error = collect($response['errors'] ?? [])->flatten()->first()
            ?: ($response['message'] ?: $fallback);
    }

    protected function leaveSuffix(?int $days): string
    {
        $days = (int) $days;

        return $days > 0 ? " {$days} leave " . ($days === 1 ? 'day is' : 'days are') . ' recorded on it.' : '';
    }

    public function createTimesheet(bool $quiet = false): bool
    {
        $this->error = null;

        if (! $this->guardEditable() || ! $this->validateLocally()) return false;

        if (! $this->hasAnythingToSave() && $this->workflow === 'ps') {
            $this->error = 'Add at least one entry before creating the timesheet.';
            return false;
        }

        $response = Api::post(
            $this->workflow === 'ps' ? '/timesheet/ps/create' : '/timesheet/pr/create',
            [
                'month_year' => $this->monthStart()->format('Y-m-d'),
                'entries' => $this->payloadEntries(),
                'notes' => $this->notes,
            ]
        );

        if (($response['status'] ?? 0) === 409) {
            // Already exists (for example created in another tab): load it and continue
            $this->loadTimesheet();
            return $this->timesheet ? $this->persistDraft($quiet) : false;
        }

        if (! $response['ok']) {
            $this->failWith($response, 'Failed to create the timesheet.');
            return false;
        }

        if (! $quiet) {
            $this->flash = 'Timesheet created.' . $this->leaveSuffix($response['data']['leave_days'] ?? 0);
        }

        $this->loadTimesheet();

        return true;
    }

    protected function persistDraft(bool $quiet = false): bool
    {
        $response = Api::put($this->workflow === 'ps' ? '/timesheet/ps/save-draft' : '/timesheet/pr/save-draft', [
            'timesheet_id' => $this->timesheet['id'],
            'entries' => $this->payloadEntries(),
            'notes' => $this->notes,
        ]);

        if (! $response['ok']) {
            $this->failWith($response, 'Failed to save the draft.');
            return false;
        }

        if (! $quiet) {
            $this->flash = 'Draft saved.' . $this->leaveSuffix($response['data']['leave_days'] ?? 0)
                . (($response['data']['template_reset'] ?? false) ? ' The client template was reset. Generate it again before sending.' : '');
        }

        return true;
    }

    public function saveDraft(): void
    {
        $this->error = null;

        if (! $this->guardEditable() || ! $this->validateLocally()) return;

        if (! $this->timesheet) {
            $this->createTimesheet();
            return;
        }

        if ($this->persistDraft()) {
            $this->loadTimesheet();
        }
    }

    public function submitForApproval(): void
    {
        $this->error = null;

        if ($this->workflow !== 'pr') return;
        if (! $this->guardEditable() || ! $this->validateLocally()) return;

        if (! $this->hasAnythingToSave()) {
            $this->error = 'Add at least one entry before submitting.';
            return;
        }

        if (! $this->timesheet) {
            if (! $this->createTimesheet(true)) return;
        } elseif (! $this->persistDraft(true)) {
            return;
        }

        $response = Api::post('/timesheet/pr/submit', ['timesheet_id' => $this->timesheet['id']]);

        if (! $response['ok']) {
            $this->failWith($response, 'Failed to submit the timesheet.');
            $this->loadTimesheet();
            return;
        }

        $this->flash = 'Timesheet submitted for approval.' . $this->leaveSuffix($response['data']['leave_days'] ?? 0)
            . (($response['data']['late'] ?? false) ? ' It was ' . $response['data']['days_late'] . ' ' . \Illuminate\Support\Str::plural('day', $response['data']['days_late']) . ' after the deadline and your approver has been told.' : '');
        $this->loadTimesheet();
    }

    public function recallTimesheet(): void
    {
        $this->error = null;

        if (! $this->timesheet) return;

        $response = Api::post(
            $this->workflow === 'ps' ? '/timesheet/ps/recall' : '/timesheet/pr/recall',
            ['timesheet_id' => $this->timesheet['id']]
        );

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to recall the timesheet.');
            return;
        }

        $this->flash = 'Timesheet recalled. It is a draft again and you can edit it.';
        $this->loadTimesheet();
    }

    public function generateTemplate(): void
    {
        $this->error = null;

        if (! $this->timesheet) {
            $this->error = 'Create the timesheet first.';
            return;
        }

        // The template must match what is on screen
        if ($this->isEditable && ($this->hasAnythingToSave())) {
            if (! $this->validateLocally() || ! $this->persistDraft(true)) return;
        }

        $response = Api::post('/timesheet/ps/generate-template', ['timesheet_id' => $this->timesheet['id']]);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to generate the template.');
            return;
        }

        $this->flash = 'Client template generated. Download it, get it signed, then upload the signed copy.';
        $this->loadTimesheet();
    }

    public function uploadSigned(): void
    {
        if (! $this->signedFile || ! $this->timesheet) {
            $this->error = 'Select a signed PDF first.';
            return;
        }

        $response = Api::upload(
            '/timesheet/ps/upload-signed',
            ['timesheet_id' => $this->timesheet['id']],
            ['signed_file' => $this->signedFile]
        );

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to upload the signed file.');
            return;
        }

        $this->flash = 'Signed file uploaded. Enter the client manager email to send it.';
        $this->signedFile = null;
        $this->loadTimesheet();
    }

    public function sendToClient(): void
    {
        if (! $this->timesheet || ! $this->clientEmail) {
            $this->error = 'Enter the client manager email first.';
            return;
        }

        $response = Api::post('/timesheet/ps/send-to-client', [
            'timesheet_id' => $this->timesheet['id'],
            'client_manager_email' => $this->clientEmail,
        ]);

        if (! $response['ok']) {
            $this->failWith($response, 'Unable to send the timesheet.');
            return;
        }

        $this->flash = 'Signed timesheet emailed to ' . $this->clientEmail . ' and a copy was stored for L2.';
        $this->loadTimesheet();
    }

    public function openHistory(): void
    {
        $this->historyItems = [];
        $this->showHistory = true;

        $response = Api::get($this->workflow === 'ps' ? '/timesheet/ps/history' : '/timesheet/pr/history');

        if ($response['ok']) {
            $this->historyItems = $response['data']['data'] ?? $response['data'] ?? [];
        }
    }

    public function closeHistory(): void
    {
        $this->showHistory = false;
        $this->historyItems = [];
    }

    public function loadHistoryMonth(string $monthYear): void
    {
        $this->monthYear = substr($monthYear, 0, 7);
        $this->closeHistory();
        $this->updatedMonthYear();
    }

    public function openPreview(): void
    {
        if (count($this->entries) === 0 && count($this->leaveDaysInMonth) === 0) {
            $this->error = 'Add at least one entry before previewing.';
            return;
        }

        $this->showPreview = true;
    }

    public function closePreview(): void
    {
        $this->showPreview = false;
    }

    public function openAiFill(): void
    {
        $this->aiPrompt = '';
        $this->aiPreview = [];
        $this->showAiFill = true;
        $this->error = null;
    }

    public function closeAiFill(): void
    {
        $this->showAiFill = false;
        $this->aiPrompt = '';
        $this->aiPreview = [];
    }

    public function generateWithAi(): void
    {
        if (strlen(trim($this->aiPrompt)) < 20) {
            $this->error = 'Write a bit more about your month (at least 20 characters).';
            return;
        }

        $this->aiGenerating = true;
        $this->error = null;
        $this->aiPreview = [];

        // Work days: weekdays minus leave days, so the AI never produces leave-day entries
        $monthStart = $this->monthStart();
        $monthEnd = $this->monthStart()->endOfMonth();

        $workDays = [];
        $cursor = $monthStart->copy();

        while ($cursor->lte($monthEnd)) {
            $dateStr = $cursor->format('Y-m-d');

            if ($this->isWorkable($cursor) && $cursor->lte(now())) {
                $workDays[] = $dateStr;
            }

            $cursor->addDay();
        }

        if (count($workDays) === 0) {
            $this->error = 'No working days available in this month yet.';
            $this->aiGenerating = false;
            return;
        }

        $projectList = collect($this->projects)->map(fn ($p) => [
            'id' => $p['id'] ?? null,
            'name' => $p['name'] ?: ($p['project_code'] ?? ''),
        ])->filter(fn ($p) => $p['id'] !== null)->values()->toArray();

        $response = Api::post('/ai/autofill-timesheet', [
            'month' => $this->monthStart()->format('Y-m-d'),
            'work_days' => $workDays,
            'projects' => $projectList,
            'description' => $this->aiPrompt,
        ]);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'AI is unavailable right now.';
            $this->aiGenerating = false;
            return;
        }

        $entries = $response['data']['entries'] ?? [];

        if (count($entries) === 0) {
            $this->error = 'The AI returned no usable entries. Try a longer description.';
            $this->aiGenerating = false;
            return;
        }

        // Sanity filter, never trust the model blindly
        $projectIds = array_map('intval', array_column($projectList, 'id'));

        $this->aiPreview = collect($entries)
            ->filter(function ($e) use ($projectIds, $workDays) {
                $date = $e['work_date'] ?? $e['date'] ?? null;
                $pid = isset($e['project_id']) ? (int) $e['project_id'] : null;

                return $date
                    && in_array($date, $workDays, true)
                    && $pid !== null
                    && in_array($pid, $projectIds, true);
            })
            ->map(fn ($e) => [
                'work_date' => $e['work_date'] ?? $e['date'],
                'project_id' => (int) $e['project_id'],
                'task_description' => mb_substr((string) ($e['task_description'] ?? $e['description'] ?? ''), 0, 200),
                'hours_worked' => number_format((float) ($e['hours'] ?? ($this->policy['daily_regular_hours'] ?? 8)), 2, '.', ''),
                'overtime_hours' => '0.00',
                'weekend_holiday_hours' => '0.00',
                'is_overtime' => false,
                'is_wfh' => false,
                'id' => null,
            ])
            ->values()
            ->toArray();

        $this->aiGenerating = false;

        if (count($this->aiPreview) === 0) {
            $this->error = 'The AI returned entries that did not match this month. Try again with more detail.';
        }
    }

    public function applyAiPreview(): void
    {
        if (count($this->aiPreview) === 0) {
            $this->error = 'Nothing to apply.';
            return;
        }

        if (! $this->guardEditable()) return;

        $entries = $this->aiPreview;
        usort($entries, fn ($a, $b) => strcmp($a['work_date'], $b['work_date']));
        $this->entries = array_values($entries);

        $this->flash = 'Timesheet filled with AI suggestions. Review before saving.';
        $this->closeAiFill();
    }

    public static function formatHours(float $hours): string
    {
        $sign = $hours < 0 ? '-' : '';
        $hours = abs($hours);
        $whole = (int) floor($hours);
        $minutes = (int) round(($hours - $whole) * 60);

        if ($minutes === 60) {
            $whole++;
            $minutes = 0;
        }

        return sprintf('%s%dh %02dm', $sign, $whole, $minutes);
    }

    public function getPreApprovedOvertimeProperty(): ?float
    {
        if (! $this->overtimeAuth) {
            return null;
        }
        return (float) ($this->overtimeAuth['approved_hours'] ?? 0);
    }

    public function getPreApprovedWeekendHolidayProperty(): ?float
    {
        if (! $this->overtimeAuth) {
            return null;
        }
        return (float) ($this->overtimeAuth['weekend_holiday_hours'] ?? 0);
    }

    public function getCanLogOvertimeProperty(): bool
    {
        if (! ($this->policy['require_overtime_pre_approval'] ?? true)) {
            return true;
        }
        return $this->preApprovedOvertime !== null && $this->preApprovedOvertime > 0;
    }

    public function getCanLogWeekendHolidayProperty(): bool
    {
        if (! ($this->policy['require_weekend_holiday_pre_approval'] ?? true)) {
            return true;
        }
        return ($this->preApprovedWeekendHoliday ?? 0) > 0;
    }

    public function getRegularCapProperty(): ?float
    {
        if ($this->overtimeAuth && isset($this->overtimeAuth['regular_hours_cap']) && $this->overtimeAuth['regular_hours_cap'] !== null) {
            return (float) $this->overtimeAuth['regular_hours_cap'];
        }
        return null;
    }

    public function getWfhDaysProperty(): int
    {
        return collect($this->entries)
            ->filter(fn ($e) => ! empty($e['is_wfh']) && ($this->hours($e['hours_worked'])
                    + $this->hours($e['overtime_hours'])
                    + $this->hours($e['weekend_holiday_hours'] ?? 0)) > 0)
            ->unique('work_date')
            ->count();
    }

    public function isWeekendDate(?string $date): bool
    {
        return ! empty($date) && Carbon::parse($date)->isWeekend();
    }

    public function addWeekendRow(): void
    {
        if (! $this->guardEditable()) return;

        if (! $this->canLogWeekendHoliday) {
            $this->error = 'Request manager pre-approval for weekend or public holiday hours first.';
            return;
        }

        $start = $this->monthStart();
        $end = app(TimesheetRulesService::class)->lastEntryDate($start, null, auth()->user());
        $approvedDates = $this->overtimeAuth['approved_dates'] ?? null;
        $dateProjects = [];
        $used = collect($this->entries)->groupBy('work_date');
        $remaining = ($this->policy['require_weekend_holiday_pre_approval'] ?? true)
            ? ($this->preApprovedWeekendHoliday ?? 0) - $this->weekendHolidayHours
            : PHP_FLOAT_MAX;
        $dateHours = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            if (! $this->isWeekendOrHoliday($key) || $this->isLeaveDay($key)) {
                continue;
            }

            $entries = collect($used->get($key, []));
            $logged = $entries->sum(fn ($row) => $this->hours($row['weekend_holiday_hours'] ?? 0));
            $dailyLimit = (float) ($this->policy['max_hours_per_day'] ?? 24);
            $budgets = $this->overtimeAuth['project_hours_by_date'][$key] ?? [
                (int) ($this->overtimeAuth['project_id'] ?? 0) => $approvedDates === null ? $dailyLimit : ($approvedDates[$key] ?? 0),
            ];
            foreach ($budgets as $scope => $approved) {
                $projectId = \App\Services\TimesheetPresentation::projectForDate($this->projects, $key, (int) $scope);
                if ($projectId === null) {
                    continue;
                }
                $consumed = $scope ? $entries->where('project_id', $scope)
                    ->sum(fn ($row) => $this->hours($row['weekend_holiday_hours'] ?? 0)) : $logged;
                $hours = min(2, $remaining, $dailyLimit - $logged, $approved - $consumed);
                if ($hours >= 0.5) {
                    $dateHours[$key] = $hours;
                    $dateProjects[$key] = $projectId;
                    break;
                }
            }
        }

        $unused = array_diff_key($dateHours, $used->all());
        $chosen = array_key_first($unused ?: $dateHours);
        if (! $chosen) {
            $this->error = 'No eligible weekend or public holiday dates have hours remaining up to today.';
            return;
        }

        $this->entries[] = $this->blankEntry($chosen, [
            'project_id' => $dateProjects[$chosen],
            'hours_worked' => '0.00',
            'overtime_hours' => '0.00',
            'weekend_holiday_hours' => number_format($dateHours[$chosen], 2, '.', ''),
        ]);
    }

    public function render()
    {
        $editable = $this->getIsEditableProperty();
        $selection = $this->loading || !$editable ? null
            : \App\Services\TimesheetTemplateSelection::resolve(
                auth()->user(), $this->entries, array_map('intval', array_column($this->projects, 'id'))
            );

        return view('livewire.employee.timesheet', ['selection' => $selection, 'editable' => $editable])
            ->layout('layouts.portal', ['title' => 'Timesheets', 'breadcrumb' => 'Timesheets']);
    }
}
