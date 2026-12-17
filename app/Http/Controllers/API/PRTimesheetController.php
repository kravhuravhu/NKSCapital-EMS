<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PRTimesheet;
use App\Models\TimesheetDetail;
use App\Models\Project;
use App\Models\User;
use App\Models\Notification;
use App\Services\AuditService;
use App\Services\ApprovalSignatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use App\Models\LeaveCalendar;
use App\Models\SystemConfig;
use App\Support\RoleCheck;
use App\Support\Access;
use App\Services\TimesheetLeaveService;
use App\Services\TimesheetRulesService;
use Illuminate\Support\Facades\DB;
use App\Services\OtpService;
use App\Services\TimesheetPolicyService;

class PRTimesheetController extends Controller
{
    private function leaveService(): TimesheetLeaveService
    {
        return app(TimesheetLeaveService::class);
    }

    private function rules(): TimesheetRulesService
    {
        return app(TimesheetRulesService::class);
    }

    private function fail(string $message, int $status = 422, array $extra = [])
    {
        return response()->json(array_merge(['status' => 'error', 'message' => $message], $extra), $status);
    }

    /**
     * Turn UI rows into storable rows. Blank rows are dropped and each row is
     * split by hour_category: standard, overtime, and weekend/holiday.
     */
    private function normalizeEntries(array $entries): array
    {
        $out = [];

        foreach ($entries as $e) {
            $standard = (float) ($e['hours_worked'] ?? 0);
            $overtime = (float) ($e['overtime_hours'] ?? 0);
            $weekendHoliday = (float) ($e['weekend_holiday_hours'] ?? 0);
            $legacyOvertime = filter_var($e['is_overtime'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($standard <= 0 && $overtime <= 0 && $weekendHoliday <= 0) {
                continue;
            }

            $projectId = ($e['project_id'] ?? '') === '' ? null : ($e['project_id'] ?? null);
            $taskDescription = trim((string) ($e['task_description'] ?? ''));

            if (($e['project_id'] ?? '') === 'other') {
                $otherProject = trim((string) ($e['other_project'] ?? ''));
                $taskDescription = 'Other — ' . $otherProject
                    . ($taskDescription !== '' ? ' | ' . $taskDescription : '');
                $projectId = null;
            }

            $base = [
                'work_date' => $e['work_date'] ?? null,
                'project_id' => $projectId,
                'task_description' => $taskDescription !== '' ? $taskDescription : null,
                'is_wfh' => filter_var($e['is_wfh'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];

            if ($legacyOvertime && $overtime <= 0 && $weekendHoliday <= 0) {
                $out[] = $base + ['hours_worked' => $standard, 'is_overtime' => true, 'hour_category' => 'overtime'];
                continue;
            }

            if ($standard > 0) {
                $out[] = $base + ['hours_worked' => $standard, 'is_overtime' => false, 'hour_category' => 'standard'];
            }

            if ($overtime > 0) {
                $out[] = $base + ['hours_worked' => $overtime, 'is_overtime' => true, 'hour_category' => 'overtime'];
            }

            if ($weekendHoliday > 0) {
                $out[] = $base + ['hours_worked' => $weekendHoliday, 'is_overtime' => false, 'hour_category' => 'weekend_holiday'];
            }
        }

        return $out;
    }

    /** Returns an error response, or null when the entries are acceptable. */
    private function checkEntries(User $user, array $entries, Carbon $month)
    {
        $validator = Validator::make(['entries' => $entries], [
            'entries' => 'present|array',
            'entries.*.work_date' => 'required|date',
            'entries.*.project_id' => 'nullable|integer|exists:projects,id',
            'entries.*.hours_worked' => 'required|numeric|min:0.5|max:24',
            'entries.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.weekend_holiday_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.task_description' => 'nullable|string|max:500',
            'entries.*.is_overtime' => 'nullable|boolean',
            'entries.*.is_wfh' => 'nullable|boolean',
        ], [
            'entries.*.work_date.required' => 'Every entry needs a date.',
            'entries.*.project_id.exists' => 'One of the selected projects is not valid.',
            'entries.*.hours_worked.min' => 'Each entry needs at least 0.5 hours.',
            'entries.*.hours_worked.max' => 'An entry cannot exceed 24 hours.',
            'entries.*.task_description.max' => 'Task descriptions are limited to 500 characters.',
        ]);

        if ($validator->fails()) {
            return $this->fail('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        foreach ($entries as $entry) {
            $taskDescription = (string) ($entry['task_description'] ?? '');
            $hasOtherProjectName = preg_match('/^Other — ([^|]+)(?: \| .*)?$/us', $taskDescription, $matches)
                && trim($matches[1]) !== '';

            if ((float) ($entry['hours_worked'] ?? 0) > 0 && empty($entry['project_id'])
                && ! $hasOtherProjectName) {
                $message = 'Select an assigned project or choose Other and enter its name.';

                return $this->fail($message, 422, [
                    'errors' => ['project_id' => [$message]],
                ]);
            }
        }

        foreach ($entries as $entry) {
            if (! Carbon::parse($entry['work_date'])->isSameMonth($month)) {
                return $this->fail('Entry dates must fall within ' . $month->format('F Y') . '.');
            }
        }

        if ($closed = $this->rules()->closedReason($month)) {
            return $this->fail($closed, 422);
        }

        if ($problems = $this->rules()->problems($user, $entries)) {
            return $this->fail($problems[0], 422, ['errors' => ['entries' => $problems]]);
        }

        $conflicts = $this->leaveService()->conflicts($user, $entries);

        if ($conflicts) {
            return $this->fail($this->leaveService()->conflictMessage($conflicts), 422, ['conflicts' => $conflicts]);
        }

        return null;
    }

    private function refreshTotals(PRTimesheet $timesheet): void
    {
        $timesheet->total_regular_hours = (float) $timesheet->details()
            ->whereIn('entry_type', ['work', 'leave'])->where('hour_category', 'standard')->sum('hours_worked');
        $timesheet->total_overtime_hours = (float) $timesheet->details()
            ->where('entry_type', 'work')->where('hour_category', 'overtime')->sum('hours_worked');
        $timesheet->total_weekend_holiday_hours = (float) $timesheet->details()
            ->where('entry_type', 'work')->where('hour_category', 'weekend_holiday')->sum('hours_worked');
        $timesheet->save();
    }

    /**
     * Bring the leave rows up to date and refuse approval when hours sit on a leave day.
     * Returns an error response, or null when the timesheet is consistent.
     */
    private function leaveGuard(PRTimesheet $timesheet)
    {
        $employee = $timesheet->user;

        $stored = $timesheet->details()->where('entry_type', 'work')->get()
            ->map(fn ($d) => ['work_date' => $d->work_date->format('Y-m-d'), 'hours_worked' => (float) $d->hours_worked])
            ->all();

        $conflicts = $this->leaveService()->conflicts($employee, $stored);

        if ($conflicts) {
            return $this->fail(
                $this->leaveService()->conflictMessage($conflicts) . ' Reject the timesheet so the employee can correct it.',
                422,
                ['conflicts' => $conflicts]
            );
        }

        $this->leaveService()->syncLeaveRows($timesheet, $employee);

        return null;
    }

    /** Render and store the approved PDF; totals are recomputed so the PDF, payroll and screens agree. */
    private function storeApprovedPdf(PRTimesheet $timesheet, ?string &$writtenPdf): array
    {
        $this->refreshTotals($timesheet);

        $details = $timesheet->details()->with('project')->orderBy('work_date')->get();

        $overtimeAuth = app(TimesheetPolicyService::class)->approvedAuthorization($timesheet->user, $timesheet->month_year);

        $selection = \App\Services\TimesheetTemplateSelection::resolve($timesheet->user, $details, null);
        $output = \App\Services\TimesheetPublication::render($selection, $timesheet, $timesheet->user, $details);
        $layout = $output === null ? null : reset($selection['groups']);
        if ($output === null) {
            $output = Pdf::loadView('pdf.pr-timesheet', [
                'timesheet' => $timesheet,
                'user' => $timesheet->user,
                'details' => $details,
                'overtime_authorization' => $overtimeAuth,
                'generated_at' => now()->format('d M Y H:i'),
            ])->output();
        }
        $writtenPdf = 'pr-timesheets/final/' . Str::uuid() . '.pdf';
        if (! Storage::disk('local')->put($writtenPdf, $output)) {
            throw new \RuntimeException('Unable to store the approved timesheet PDF.');
        }

        $digest = hash('sha256', $output);
        AuditService::log('PR_FINAL_PDF_STORED', 'pr_timesheets', $timesheet->id, null, [
            'pdf_hash'=>$digest, 'client_id'=>$layout['client_id'] ?? null,
            'published_revision'=>$layout['published_revision'] ?? null,
        ]);

        return [$writtenPdf, $digest];
    }

    /** Run approval side effects with the row locked, and discard a new file on rollback. */
    private function approvalTransaction(callable $callback)
    {
        $writtenPdf = null;

        try {
            return DB::transaction(function () use ($callback, &$writtenPdf) {
                return $callback($writtenPdf);
            });
        } catch (\Throwable $exception) {
            // An after-commit notification failure may be raised after the
            // approved row has already committed.
            if ($writtenPdf !== null && ! PRTimesheet::where('pdf_path', $writtenPdf)->exists()) {
                Storage::disk('local')->delete($writtenPdf);
            }

            throw $exception;
        }
    }

    private function signatureFor(User $user): ?object
    {
        $signatures = app(ApprovalSignatureService::class);

        return $signatures->canManageOwnSignature($user) ? $signatures->current($user) : null;
    }

    private function finalizeSigned(
        PRTimesheet $timesheet,
        User $actor,
        object $signature,
        string $level,
        ?string $comment,
        ?string &$writtenPdf
    ): void {
        $approvedAt = now('UTC');
        // The signed snapshot stores UTC. Eloquent's ordinary datetime columns use app time.
        $localApproval = $approvedAt->copy()->setTimezone(config('app.timezone'));
        $timesheet->status = 'approved';
        $timesheet->final_approver_id = $actor->id;
        $timesheet->final_approver_name = $actor->full_name;
        $timesheet->final_approval_level = $level;
        $timesheet->final_approved_at = $approvedAt->format('Y-m-d H:i:s.u');
        $timesheet->final_signature_source = $signature->signature_source;
        $timesheet->final_signature_png = $signature->signature_png;

        if ($level === 'l1') {
            $timesheet->level1_approved_at = $localApproval;
            $timesheet->level1_approval_comment = $comment;
        } else {
            $timesheet->level2_approver_id = $actor->id;
            $timesheet->level2_approved_at = $localApproval;
            $timesheet->level2_rejection_reason = null;
            $timesheet->level2_approval_comment = $comment;
        }

        [$timesheet->pdf_path, $timesheet->pdf_hash] = $this->storeApprovedPdf($timesheet, $writtenPdf);
        $timesheet->save();
    }

    private function signedPdfUrl(PRTimesheet $timesheet): string
    {
        return route('portal.timesheets.approved-pdf', ['timesheet' => $timesheet->id], false);
    }

    /** Everyone who can run the payroll export page. */
    private function notifyPayrollTeam(PRTimesheet $timesheet): void
    {
        $recipients = User::whereIn('role', ['director', 'operational_manager', 'admin', 'super_admin'])
            ->where('is_active', true)
            ->where('id', '!=', $timesheet->user_id)
            ->get();

        foreach ($recipients as $recipient) {
            Notification::create([
                'user_id' => $recipient->id,
                'type' => 'PAYROLL_READY',
                'action_url' => $this->signedPdfUrl($timesheet),
                'action_label' => 'View approved timesheet',
                'title' => 'Timesheet Ready for Payroll',
                'message' => "Timesheet for {$timesheet->user->full_name} ({$timesheet->month_year->format('F Y')}) is approved and ready for payroll export.",
                'reference_id' => $timesheet->id,
                'reference_type' => PRTimesheet::class,
            ]);
        }
    }

    /**
     * POST /api/v1/timesheet/pr/create
     */
    public function create(Request $request)
    {
        $user = Auth::user();

        if ($user->employee_type !== 'pr') {
            return $this->fail('Only Projects employees can create PR timesheets', 403);
        }

        $validator = Validator::make($request->all(), [
            'month_year' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return $this->fail('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        $month = Carbon::parse($request->month_year)->startOfMonth();

        $existing = PRTimesheet::where('user_id', $user->id)
            ->where('month_year', $month->format('Y-m-d'))
            ->first();

        if ($existing) {
            return $this->fail('Timesheet already exists for this month', 409, [
                'data' => ['timesheet_id' => $existing->id],
            ]);
        }

        if ($month->gt(now()->startOfMonth())) {
            return $this->fail('You cannot start a timesheet for a month that has not begun.');
        }

        $entries = $this->normalizeEntries((array) $request->input('entries', []));

        if ($error = $this->checkEntries($user, $entries, $month)) {
            return $error;
        }

        $leaveDays = 0;

        $timesheet = DB::transaction(function () use ($user, $month, $request, $entries, &$leaveDays) {
            $timesheet = PRTimesheet::create([
                'user_id' => $user->id,
                'month_year' => $month->format('Y-m-d'),
                'status' => 'draft',
                'notes' => $request->notes,
            ]);

            $this->saveEntries($timesheet, $entries);
            $leaveDays = $this->leaveService()->syncLeaveRows($timesheet, $user);
            $this->refreshTotals($timesheet);

            return $timesheet;
        });

        AuditService::log(
            action: 'PR_TIMESHEET_CREATED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            newValues: ['month_year' => $month->format('Y-m-d'), 'leave_days' => $leaveDays]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'PR timesheet created successfully',
            'data' => [
                'timesheet' => $timesheet->load('details.project'),
                'total_hours' => $timesheet->total_hours,
                'leave_days' => $leaveDays,
            ],
        ], 201);
    }

    /**
     * PUT /api/v1/timesheet/pr/save-draft
     */
    public function saveDraft(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'entries' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return $this->fail('Validation failed', 422, [
                'errors' => $validator->errors()
            ]);
        }

        return DB::transaction(fn () => $this->saveDraftLocked($request));
    }

    private function saveDraftLocked(Request $request)
    {
        $user = Auth::user();

        $timesheet = PRTimesheet::where('user_id', $user->id)->lockForUpdate()
            ->findOrFail($request->timesheet_id);

        if (!in_array($timesheet->status, ['draft', 'rejected'], true)) {
            return $this->fail(
                'Only draft or rejected timesheets can be edited',
                422,
                ['current_status' => $timesheet->status]
            );
        }

        $month = Carbon::parse($timesheet->month_year)->startOfMonth();

        $entries = $this->normalizeEntries(
            (array) $request->input('entries', [])
        );

        if ($error = $this->checkEntries($user, $entries, $month)) {
            return $error;
        }

        $leaveDays = 0;

        DB::transaction(function () use (
            $timesheet,
            $user,
            $request,
            $entries,
            &$leaveDays
        ) {
            // Reset rejected timesheets to draft.
            $timesheet->status = 'draft';

            // Clear previous rejection information.
            $timesheet->level1_rejection_reason = null;
            $timesheet->level2_rejection_reason = null;

            $timesheet->level1_approver_id = null;
            $timesheet->level2_approver_id = null;

            $timesheet->level1_approved_at = null;
            $timesheet->level2_approved_at = null;

            $timesheet->level1_approval_comment = null;
            $timesheet->level2_approval_comment = null;

            $timesheet->save();

            // Replace existing work entries.
            $timesheet->details()
                ->where('entry_type', 'work')
                ->delete();

            $this->saveEntries($timesheet, $entries);

            if ($request->has('notes')) {
                $timesheet->notes = $request->notes;
                $timesheet->save();
            }

            $leaveDays = $this->leaveService()->syncLeaveRows(
                $timesheet,
                $user
            );

            $this->refreshTotals($timesheet);
        });

        AuditService::log(
            action: 'PR_DRAFT_SAVED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'entries_count' => count($entries),
                'leave_days' => $leaveDays,
                'status' => 'draft',
            ],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Draft saved successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'total_hours' => $timesheet->total_hours,
                'entries_count' => count($entries),
                'leave_days' => $leaveDays,
                'status' => $timesheet->status,
            ],
        ], 200);
    }

    /**
     * Monthly caps. A configured value wins; otherwise the regular cap is the
     * month's working days (weekdays minus leave) at 8 hours each.
     */
    private function hourLimits(User $user, Carbon $month, int $leaveDays): array
    {
        return app(TimesheetPolicyService::class)->limitsFor($user, $month, $leaveDays);
    }

    /**
     * POST /api/v1/timesheet/pr/submit
     */
    public function submit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
        ]);

        if ($validator->fails()) {
            return $this->fail('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        return DB::transaction(fn () => $this->submitLocked($request));
    }

    private function submitLocked(Request $request)
    {
        $user = Auth::user();
        $timesheet = PRTimesheet::where('user_id', $user->id)->lockForUpdate()->findOrFail($request->timesheet_id);

        if (! $timesheet->canSubmit()) {
            return $this->fail('Timesheet cannot be submitted in current status', 422, [
                'current_status' => $timesheet->status,
            ]);
        }

        $month = Carbon::parse($timesheet->month_year)->startOfMonth();

        // Leave approved since the last save must not sit under logged hours.
        $stored = $timesheet->details()->where('entry_type', 'work')->get()
            ->map(fn ($d) => ['work_date' => $d->work_date->format('Y-m-d'), 'hours_worked' => (float) $d->hours_worked])
            ->all();

        if ($closed = $this->rules()->closedReason($month)) {
            return $this->fail($closed, 422);
        }

        $storedForRules = $timesheet->details()->where('entry_type', 'work')->get()
            ->map(fn ($d) => [
                'work_date' => $d->work_date->format('Y-m-d'),
                'project_id' => $d->project_id,
                'hours_worked' => (float) $d->hours_worked,
                'hour_category' => $d->hour_category,
                'is_overtime' => (bool) $d->is_overtime,
                'is_wfh' => (bool) $d->is_wfh,
            ])
            ->all();

        if ($problems = $this->rules()->problems($user, $storedForRules)) {
            return $this->fail($problems[0], 422, ['errors' => ['entries' => $problems]]);
        }

        $conflicts = $this->leaveService()->conflicts($user, $stored);

        if ($conflicts) {
            return $this->fail($this->leaveService()->conflictMessage($conflicts), 422, ['conflicts' => $conflicts]);
        }

        // Snapshot leave onto the timesheet so the approved record shows it.
        $leaveDays = $this->leaveService()->syncLeaveRows($timesheet, $user);
        $workRows = $timesheet->details()->where('entry_type', 'work')->count();

        if ($workRows === 0 && $leaveDays === 0) {
            return $this->fail('Cannot submit an empty timesheet');
        }

        // Sum by hour_category so weekend_holiday rows are never mis-counted as standard.
        $totalRegular = (float) $timesheet->details()
            ->where('entry_type', 'work')->where('hour_category', 'standard')->sum('hours_worked');
        $totalOvertime = (float) $timesheet->details()
            ->where('entry_type', 'work')->where('hour_category', 'overtime')->sum('hours_worked');
        $totalWeekendHoliday = (float) $timesheet->details()
            ->where('entry_type', 'work')->where('hour_category', 'weekend_holiday')->sum('hours_worked');

        $limits = $this->hourLimits($user, $month, $leaveDays);

        if ($limits['regular'] !== null && $totalRegular > $limits['regular']) {
            return $this->fail("Regular hours ({$totalRegular}) exceed the {$limits['regular']} hours allowed for this month.", 422, [
                'regular_hours' => $totalRegular,
            ]);
        }

        if ($totalOvertime > $limits['overtime']) {
            return $this->fail("Overtime hours ({$totalOvertime}) exceed the {$limits['overtime']} hours allowed for this month.", 422, [
                'overtime_hours' => $totalOvertime,
            ]);
        }

        if ($totalWeekendHoliday > $limits['weekend_holiday']) {
            return $this->fail("Weekend / public holiday hours ({$totalWeekendHoliday}) exceed the {$limits['weekend_holiday']} hours allowed for this month.", 422, [
                'weekend_holiday_hours' => $totalWeekendHoliday,
            ]);
        }

        $loggedPmIds = $timesheet->details()->where('entry_type', 'work')
            ->with('project:id,project_manager_id')->get()
            ->pluck('project.project_manager_id')->filter()->unique();

        $l1ApproverId = collect([
            $loggedPmIds->count() === 1 ? $loggedPmIds->first() : null,
            $user->project?->project_manager_id,
            $user->manager_id,
        ])->first(fn ($id) => $id && (int) $id !== (int) $user->id);

        if (! $l1ApproverId) {
            return $this->fail('No approver is assigned to you (project manager or line manager). Ask an administrator to assign one, then submit again.');
        }

        [$late, $daysLate] = $this->rules()->lateness($month);

        $timesheet->status = 'pending_l1';
        $timesheet->submitted_at = now();
        $timesheet->level1_approver_id = $l1ApproverId;
        $timesheet->level2_approver_id = null;
        $timesheet->total_regular_hours = $totalRegular + (float) $timesheet->details()->where('entry_type', 'leave')->sum('hours_worked');
        $timesheet->total_overtime_hours = $totalOvertime;
        $timesheet->total_weekend_holiday_hours = $totalWeekendHoliday;
        // Clear stale rejection and approval data so a resubmitted timesheet starts clean.
        $timesheet->level1_rejection_reason = null;
        $timesheet->level2_rejection_reason = null;
        $timesheet->level1_approved_at = null;
        $timesheet->level2_approved_at = null;
        $timesheet->level1_approval_comment = null;
        $timesheet->level2_approval_comment = null;
        $timesheet->save();

        $period = $timesheet->month_year->format('F Y');
        $lateNote = $late
            ? " Submitted {$daysLate} " . ($daysLate === 1 ? 'day' : 'days') . ' after the ' . $this->rules()->deadline($month)->format('d M') . ' deadline.'
            : '';
        $leaveNote = $leaveDays > 0 ? " It records {$leaveDays} leave " . ($leaveDays === 1 ? 'day' : 'days') . '.' : '';

        Notification::create([
            'user_id' => $l1ApproverId,
            'type' => 'TIMESHEET_PENDING_L1',
            'title' => 'Timesheet Pending L1 Approval',
            'message' => "{$user->full_name} submitted a timesheet for {$period} awaiting your approval.{$leaveNote}{$lateNote}",
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
        ]);

        Notification::create([
            'user_id' => $user->id,
            'type' => 'TIMESHEET_SUBMITTED',
            'title' => 'Timesheet Submitted',
            'message' => "Your timesheet for {$period} was submitted for L1 approval.{$leaveNote}{$lateNote}",
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
        ]);

        AuditService::log(
            action: 'PR_TIMESHEET_SUBMITTED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'total_regular_hours' => $totalRegular,
                'total_overtime_hours' => $totalOvertime,
                'total_weekend_holiday_hours' => $totalWeekendHoliday,
                'leave_days' => $leaveDays,
                'l1_approver_id' => $l1ApproverId,
                'late' => $late,
                'days_late' => $daysLate,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet submitted for L1 approval',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'total_regular_hours' => $totalRegular,
                'total_overtime_hours' => $totalOvertime,
                'total_weekend_holiday_hours' => $totalWeekendHoliday,
                'leave_days' => $leaveDays,
                'l1_approver_id' => $l1ApproverId,
                'late' => $late,
                'days_late' => $daysLate,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/pr/approve/l1
     */
    public function approveL1(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'comment' => 'nullable|string|max:500',
            'approval_route' => 'sometimes|required|in:final,forward',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return $this->approvalTransaction(fn (&$writtenPdf) => $this->approveL1Locked($request, $writtenPdf));
    }

    private function approveL1Locked(Request $request, ?string &$writtenPdf)
    {
        $user = Auth::user();

        $timesheet = PRTimesheet::lockForUpdate()->findOrFail($request->timesheet_id);

        if (
            !Access::actsAs(
                $user,
                $timesheet->level1_approver_id,
                'timesheet'
            )
            || (int) $timesheet->user_id === (int) $user->id
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are not authorized to approve this timesheet as L1',
            ], 403);
        }

        if (!$timesheet->canApproveL1()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet is not pending L1 approval',
                'current_status' => $timesheet->status,
            ], 422);
        }

        $final = $request->input('approval_route', 'forward') === 'final';
        $signature = $final ? $this->signatureFor($user) : null;
        if ($final && ! $signature) {
            return $this->fail('Save your own approval signature in My Profile before finalizing a timesheet.');
        }

        if ($error = $this->leaveGuard($timesheet)) {
            return $error;
        }

        if ($final) {
            $timesheet->level2_approver_id = null;
            $timesheet->level2_approved_at = null;
            $this->finalizeSigned($timesheet, $user, $signature, 'l1', $request->comment, $writtenPdf);

            Notification::create([
                'user_id' => $timesheet->user_id,
                'type' => 'TIMESHEET_APPROVED',
                'title' => 'Timesheet Fully Approved',
                'message' => "Your timesheet for {$timesheet->month_year->format('F Y')} was finalized at L1."
                        . ($request->comment ? " Note: {$request->comment}" : ''),
                'reference_id' => $timesheet->id,
                'reference_type' => PRTimesheet::class,
                'action_url' => $this->signedPdfUrl($timesheet),
                'action_label' => 'View approved timesheet',
            ]);

            $this->notifyPayrollTeam($timesheet);
            AuditService::log(
                action: 'PR_L1_FINAL_APPROVED',
                tableName: 'pr_timesheets',
                recordId: $timesheet->id,
                oldValues: ['status' => 'pending_l1'],
                newValues: ['status' => 'approved', 'final_approver_id' => $user->id, 'pdf_hash' => $timesheet->pdf_hash],
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Timesheet finalized at L1.',
                'data' => [
                    'timesheet_id' => $timesheet->id,
                    'status' => $timesheet->status,
                    'final_approval_level' => $timesheet->final_approval_level,
                    'pdf_url' => $this->signedPdfUrl($timesheet),
                    'pdf_hash' => $timesheet->pdf_hash,
                ],
            ]);
        }

        // Find all active L2 approvers.
        $l2Approvers = User::whereIn('role', [
            'operational_manager',
            'director'
        ])
            ->where('is_active', true)
            ->where('id', '!=', $timesheet->user_id)
            ->get();

        if ($l2Approvers->isEmpty()) {
            AuditService::logError(
                action: 'PR_L1_APPROVE_NO_L2',
                tableName: 'pr_timesheets',
                recordId: $timesheet->id,
                errorMessage: 'No active L2 approver exists.',
                context: [
                    'l1_approver_id' => $user->id
                ]
            );

            return response()->json([
                'status' => 'error',
                'message' => 'No active L2 approver is configured. Ask an administrator to activate an operational manager or director before this timesheet can proceed.',
            ], 422);
        }

        // Move to L2 without assigning one specific approver.
        $timesheet->status = 'pending_l2';
        $timesheet->level1_approved_at = now();
        $timesheet->level2_approver_id = null;
        $timesheet->level1_approval_comment = $request->comment;

        $timesheet->save();

        // Notify every active L2 approver.
        foreach ($l2Approvers as $l2) {
            Notification::create([
                'user_id' => $l2->id,
                'type' => 'TIMESHEET_PENDING_L2',
                'title' => 'Timesheet Pending L2 Approval',
                'message' => "Timesheet for {$timesheet->user->full_name} ({$timesheet->month_year->format('F Y')}) is awaiting final approval.",
                'reference_id' => $timesheet->id,
                'reference_type' => PRTimesheet::class,
            ]);
        }

        AuditService::log(
            action: 'PR_L1_APPROVED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: [
                'status' => 'pending_l1'
            ],
            newValues: [
                'status' => 'pending_l2',
                'comment' => $request->comment,
                'level2_approver_id' => null,
                'l2_notified_users' => $l2Approvers->pluck('id')->all(),
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet approved at L1 successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'level1_approved_at' => $timesheet->level1_approved_at,
                'l2_approver_id' => null,
                'l2_notified_users' => $l2Approvers->pluck('id')->all(),
            ],
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/pr/reject/l1
     */
    public function rejectL1(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        return DB::transaction(fn () => $this->rejectL1Locked($request));
    }

    private function rejectL1Locked(Request $request)
    {
        $user = Auth::user();
        $timesheet = PRTimesheet::lockForUpdate()->findOrFail($request->timesheet_id);

        if (! Access::actsAs($user, $timesheet->level1_approver_id, 'timesheet') || $timesheet->user_id === $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are not authorized to reject this timesheet'
            ], 403);
        }

        if (!$timesheet->canApproveL1()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet is not pending L1 approval'
            ], 422);
        }

        $timesheet->status = 'rejected';
        $timesheet->level1_rejection_reason = $request->reason;
        $timesheet->save();

        Notification::create([
            'user_id' => $timesheet->user_id,
            'type' => 'TIMESHEET_L1_REJECTED',
            'title' => 'Timesheet Rejected by L1',
            'message' => "Your timesheet for {$timesheet->month_year->format('F Y')} was rejected. Reason: {$request->reason}",
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
        ]);

        AuditService::log(
            action: 'PR_L1_REJECTED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: ['status' => 'pending_l1'],
            newValues: ['status' => 'rejected', 'reason' => $request->reason]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet rejected at L1',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'reason' => $timesheet->level1_rejection_reason,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/pr/approve/l2
     */
    public function approveL2(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'challenge_token' => 'required|string',
            '2fa_code' => 'required|string|size:6',
            'comment' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return $this->approvalTransaction(fn (&$writtenPdf) => $this->approveL2Locked($request, $writtenPdf));
    }

    private function approveL2Locked(Request $request, ?string &$writtenPdf)
    {
        $user = Auth::user();

        // Load the timesheet before performing authorization.
        $timesheet = PRTimesheet::lockForUpdate()->findOrFail($request->timesheet_id);

        if (!$timesheet->canApproveL2()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet is not pending L2 approval',
                'current_status' => $timesheet->status,
            ], 422);
        }

        // Determine whether this user can approve L2.
        $canActL2 = (
            $timesheet->level2_approver_id === null
            && RoleCheck::has($user, [
                'director',
                'operational_manager',
                'admin',
                'super_admin'
            ])
        ) || (
            $timesheet->level2_approver_id !== null
            && Access::actsAs(
                $user,
                $timesheet->level2_approver_id,
                'timesheet'
            )
        );

        if (
            !$canActL2
            || (int) $timesheet->user_id === (int) $user->id
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are not authorized for L2 approval',
            ], 403);
        }

        // Verify that 2FA is enabled.
        if (!$user->two_factor_enabled) {
            return response()->json([
                'status' => 'error',
                'message' => '2FA is not enabled. Enable Email OTP on your security page first.',
                'requires_2fa_setup' => true,
            ], 403);
        }

        $signature = $this->signatureFor($user);
        if (! $signature) {
            return $this->fail('Save your own approval signature in My Profile before finalizing a timesheet.');
        }

        try {
            $verifiedUser = app(OtpService::class)->verify(
                $request->input('challenge_token'),
                $request->input('2fa_code')
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ((int) $verifiedUser->id !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Verification code does not match your account.',
            ], 403);
        }

        // Recheck leave conflicts before approval.
        if ($error = $this->leaveGuard($timesheet)) {
            return $error;
        }

        $this->finalizeSigned($timesheet, $user, $signature, 'l2', $request->comment, $writtenPdf);
        $pdfHash = $timesheet->pdf_hash;

        // Notify employee.
        Notification::create([
            'user_id' => $timesheet->user_id,
            'type' => 'TIMESHEET_APPROVED',
            'title' => 'Timesheet Fully Approved',
            'message' => "Your timesheet for {$timesheet->month_year->format('F Y')} has been fully approved and is ready for payroll processing."
                . ($request->comment ? " Note: {$request->comment}" : ''),
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
            'action_url' => $this->signedPdfUrl($timesheet),
            'action_label' => 'View approved timesheet',
        ]);

        // Notify payroll team.
        $this->notifyPayrollTeam($timesheet);

        AuditService::log(
            action: 'PR_L2_APPROVED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: [
                'status' => 'pending_l2',
                'level2_approver_id' => null,
            ],
            newValues: [
                'status' => 'approved',
                'level2_approver_id' => $user->id,
                'pdf_hash' => $pdfHash,
                'comment' => $request->comment,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet approved at L2 successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'level2_approver_id' => $timesheet->level2_approver_id,
                'level2_approved_at' => $timesheet->level2_approved_at,
                'pdf_url' => $this->signedPdfUrl($timesheet),
                'pdf_hash' => $pdfHash,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/pr/reject/l2
     */
    public function rejectL2(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return DB::transaction(fn () => $this->rejectL2Locked($request));
    }

    private function rejectL2Locked(Request $request)
    {
        $user = Auth::user();

        $timesheet = PRTimesheet::lockForUpdate()->findOrFail($request->timesheet_id);

        if (!$timesheet->canApproveL2()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet is not pending L2 approval',
                'current_status' => $timesheet->status,
            ], 422);
        }

        // Allow unassigned L2 pool approval or delegated approval.
        $canActL2 = (
            $timesheet->level2_approver_id === null
            && RoleCheck::has($user, [
                'director',
                'operational_manager',
                'admin',
                'super_admin'
            ])
        ) || (
            $timesheet->level2_approver_id !== null
            && Access::actsAs(
                $user,
                $timesheet->level2_approver_id,
                'timesheet'
            )
        );

        if (
            !$canActL2
            || (int) $timesheet->user_id === (int) $user->id
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are not authorized for L2 rejection',
            ], 403);
        }

        // Record the person who actually rejected the timesheet.
        $timesheet->level2_approver_id = $user->id;
        $timesheet->status = 'rejected';
        $timesheet->level2_rejection_reason = $request->reason;

        $timesheet->save();

        Notification::create([
            'user_id' => $timesheet->user_id,
            'type' => 'TIMESHEET_L2_REJECTED',
            'title' => 'Timesheet Rejected by L2',
            'message' => "Your timesheet for {$timesheet->month_year->format('F Y')} was rejected. Reason: {$request->reason}",
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
        ]);

        AuditService::log(
            action: 'PR_L2_REJECTED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: [
                'status' => 'pending_l2',
            ],
            newValues: [
                'status' => 'rejected',
                'level2_approver_id' => $user->id,
                'reason' => $request->reason,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet rejected at L2',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'level2_approver_id' => $timesheet->level2_approver_id,
                'reason' => $timesheet->level2_rejection_reason,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/pr/recall
     */
    public function recall(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        return DB::transaction(fn () => $this->recallLocked($request));
    }

    private function recallLocked(Request $request)
    {
        $user = Auth::user();
        $timesheet = PRTimesheet::where('user_id', $user->id)->lockForUpdate()
            ->findOrFail($request->timesheet_id);

        if (!$timesheet->canRecall()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot recall timesheet in current status',
                'current_status' => $timesheet->status
            ], 422);
        }

        $oldStatus = $timesheet->status;
        $approverToTell = $oldStatus === 'pending_l1' ? $timesheet->level1_approver_id : $timesheet->level2_approver_id;
        $timesheet->status = 'draft';
        $timesheet->level1_approver_id = null;
        $timesheet->level2_approver_id = null;
        $timesheet->save();

        if ($approverToTell) {
            Notification::create([
                'user_id' => $approverToTell,
                'type' => 'TIMESHEET_RECALLED',
                'title' => 'Timesheet Withdrawn',
                'message' => "{$user->full_name} recalled their timesheet for {$timesheet->month_year->format('F Y')}. It no longer needs your review.",
                'reference_id' => $timesheet->id,
                'reference_type' => PRTimesheet::class,
            ]);
        }

        AuditService::log(
            action: 'PR_TIMESHEET_RECALLED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'draft']
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet recalled successfully',
            'data' => ['timesheet_id' => $timesheet->id, 'status' => $timesheet->status]
        ], 200);
    }

    public function approvedPdf(Request $request, PRTimesheet $timesheet)
    {
        abort_unless($this->canViewTimesheet($request->user(), $timesheet), 403);
        abort_unless($timesheet->isApproved() && $timesheet->pdf_path, 404);

        $disk = Storage::disk($timesheet->hasSignedFinalPdf() ? 'local' : 'public');
        abort_unless($disk->exists($timesheet->pdf_path), 404);

        if ($timesheet->hasSignedFinalPdf() && $timesheet->pdf_hash) {
            abort_unless(hash_equals($timesheet->pdf_hash, hash_file('sha256', $disk->path($timesheet->pdf_path))),
                409, 'The approved PDF failed its integrity check. Contact your administrator.');
        }

        return $disk->response(
            $timesheet->pdf_path,
            'approved-timesheet-' . $timesheet->month_year->format('Y-m') . '.pdf',
            ['Cache-Control' => 'private, no-store', 'Content-Type' => 'application/pdf'],
        );
    }

    private function canViewTimesheet(User $user, PRTimesheet $timesheet): bool
    {
        return (int) $user->id === (int) $timesheet->user_id
            || Access::actsAs($user, $timesheet->level1_approver_id, 'timesheet')
            || Access::actsAs($user, $timesheet->level2_approver_id, 'timesheet')
            || Access::canManageEmployee($user, $timesheet->user_id, 'timesheet');
    }

    /**
     * GET /api/v1/timesheet/pr/{id}
     */
    public function show($id)
    {
        $user = Auth::user();
        $timesheet = PRTimesheet::with([
            'details.project',
            'user:id,first_name,last_name,employee_number,email',
            'level1Approver:id,first_name,last_name',
            'level2Approver:id,first_name,last_name'
        ])->findOrFail($id);

        $overtimeAuth = app(TimesheetPolicyService::class)->approvedAuthorization($timesheet->user, $timesheet->month_year);

        if (! $this->canViewTimesheet($user, $timesheet)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to view this timesheet'
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'timesheet' => $timesheet,
                'pdf_url' => $timesheet->isApproved() && $timesheet->pdf_path ? $this->signedPdfUrl($timesheet) : null,
                'total_hours' => $timesheet->total_hours,
                'overtime_authorization' => $overtimeAuth,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/pr/list
     */
    public function list(Request $request)
    {
        $user = Auth::user();
        $query = PRTimesheet::with('details')->where('user_id', $user->id);

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $timesheets = $query->orderBy('month_year', 'desc')
            ->paginate($request->per_page ?? 15);

        return response()->json([
            'status' => 'success',
            'data' => $timesheets
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/pr/history
     */
    public function history(Request $request)
    {
        $user = Auth::user();
        $timesheets = PRTimesheet::with('details')
            ->where('user_id', $user->id)
            ->orderBy('month_year', 'desc')
            ->limit(12)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $timesheets->map(function($ts) {
                return [
                    'id' => $ts->id,
                    'month_year' => $ts->month_year->format('F Y'),
                    'status' => $ts->status,
                    'total_regular_hours' => $ts->total_regular_hours,
                    'total_overtime_hours' => $ts->total_overtime_hours,
                    'total_weekend_holiday_hours' => $ts->total_weekend_holiday_hours,
                    'submitted_at' => $ts->submitted_at,
                    'level1_approved_at' => $ts->level1_approved_at,
                    'level2_approved_at' => $ts->level2_approved_at,
                    'final_approved_at' => $ts->approvedAt()?->toIso8601String(),
                    'rejection_reason' => $ts->level1_rejection_reason ?? $ts->level2_rejection_reason,
                ];
            })
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/pr/pending/l1
     */
    public function pendingL1()
    {
        $user = Auth::user();

        $approverIds = Access::approverIds($user, 'timesheet');

        if (!RoleCheck::has($user, ['manager', 'admin', 'super_admin', 'director']) && count($approverIds) === 1) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized'
            ], 403);
        }

        $timesheets = PRTimesheet::with([
            'details.project',
            'user:id,first_name,last_name,employee_number'
        ])
            ->where('status', 'pending_l1')
            ->whereIn('level1_approver_id', $approverIds)
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $timesheets
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/pr/pending/l2
     */
    public function pendingL2()
    {
        $user = Auth::user();

        $approverIds = Access::approverIds($user, 'timesheet');

        $canAccessL2Pool = RoleCheck::has($user, [
            'director',
            'operational_manager',
            'admin',
            'super_admin'
        ]);

        if (!$canAccessL2Pool && empty($approverIds)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized',
            ], 403);
        }

        $timesheets = PRTimesheet::with([
            'details.project',
            'user:id,first_name,last_name,employee_number',
            'level1Approver:id,first_name,last_name',
        ])
            ->where('status', 'pending_l2')
            ->where('user_id', '!=', $user->id)
            ->where(function ($query) use (
                $canAccessL2Pool,
                $approverIds
            ) {
                if ($canAccessL2Pool) {
                    $query->whereNull('level2_approver_id');
                }

                if (!empty($approverIds)) {
                    $query->orWhereIn(
                        'level2_approver_id',
                        $approverIds
                    );
                }
            })
            ->orderBy('level1_approved_at', 'asc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $timesheets,
        ], 200);
    }

    /**
     * Helper: Save timesheet entries
     */
    private function saveEntries(PRTimesheet $timesheet, array $entries): void
    {
        foreach ($entries as $entry) {
            TimesheetDetail::create([
                'timesheet_parent_id' => $timesheet->id,
                'timesheet_parent_type' => PRTimesheet::class,
                'work_date' => $entry['work_date'],
                'project_id' => $entry['project_id'],
                'hours_worked' => $entry['hours_worked'],
                'is_overtime' => $entry['is_overtime'] ?? false,
                'hour_category' => $entry['hour_category'] ?? 'standard',
                'task_description' => $entry['task_description'] ?? null,
                'is_billable' => true,
                'is_wfh' => (bool) ($entry['is_wfh'] ?? false),
            ]);
        }
    }

    /**
     * POST /api/v1/timesheet/pr/override/l2
     *
     * Director-only override that transitions a rejected timesheet to approved.
     * Requires 2FA and a written justification. Writes a critical-severity
     * audit entry distinct from the normal L2 approval path.
     */
    public function overrideL2(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:pr_timesheets,id',
            'challenge_token' => 'required|string',
            '2fa_code' => 'required|string|size:6',
            'comment' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return $this->approvalTransaction(fn (&$writtenPdf) => $this->overrideL2Locked($request, $writtenPdf));
    }

    private function overrideL2Locked(Request $request, ?string &$writtenPdf)
    {
        $user = Auth::user();

        // Only authorized senior management can override.
        if (!RoleCheck::has($user, [
            'director',
            'operational_manager',
            'super_admin'
        ])) {
            AuditService::logWarning(
                'PR_OVERRIDE_UNAUTHORIZED',
                'pr_timesheets',
                0,
                [
                    'actor_id' => $user->id,
                    'actor_role' => $user->role,
                    'timesheet_id' => $request->timesheet_id,
                ]
            );

            return response()->json([
                'status' => 'error',
                'message' => 'Only a Director or Operational Manager may override a rejection.',
            ], 403);
        }

        $timesheet = PRTimesheet::lockForUpdate()->findOrFail($request->timesheet_id);

        if ((int) $timesheet->user_id === (int) $user->id) {
            return $this->fail('You cannot override your own timesheet.', 403);
        }

        if ($timesheet->status !== 'rejected') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only rejected timesheets can be overridden.',
                'current_status' => $timesheet->status,
            ], 422);
        }

        // Prevent the original rejecting approver from overriding their own rejection.
        $rejectedAtL2ByUser =
            (int) $timesheet->level2_approver_id === (int) $user->id
            && !empty($timesheet->level2_rejection_reason);

        $rejectedAtL1ByUser =
            (int) $timesheet->level1_approver_id === (int) $user->id
            && !empty($timesheet->level1_rejection_reason);

        if ($rejectedAtL2ByUser || $rejectedAtL1ByUser) {
            AuditService::logWarning(
                'PR_OVERRIDE_CONFLICT_OF_INTEREST',
                'pr_timesheets',
                $timesheet->id,
                [
                    'actor_id' => $user->id,
                    'rejected_at_l1' => $rejectedAtL1ByUser,
                    'rejected_at_l2' => $rejectedAtL2ByUser,
                ]
            );

            return response()->json([
                'status' => 'error',
                'message' => 'You cannot override your own rejection. Another director must review this timesheet.',
            ], 403);
        }

        // Require 2FA.
        if (!$user->two_factor_enabled) {
            return response()->json([
                'status' => 'error',
                'message' => '2FA is not enabled. Enable Email OTP on your security page first.',
                'requires_2fa_setup' => true,
            ], 403);
        }

        $signature = $this->signatureFor($user);
        if (! $signature) {
            return $this->fail('Save your own approval signature in My Profile before finalizing a timesheet.');
        }

        try {
            $verifiedUser = app(OtpService::class)->verify(
                $request->input('challenge_token'),
                $request->input('2fa_code')
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ((int) $verifiedUser->id !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Verification code does not match your account.',
            ], 403);
        }

        $originalReason = $timesheet->level2_rejection_reason
            ?? $timesheet->level1_rejection_reason
            ?? null;

        // IMPORTANT: Check leave conflicts BEFORE generating the PDF.
        if ($error = $this->leaveGuard($timesheet)) {
            return $error;
        }

        $this->finalizeSigned($timesheet, $user, $signature, 'l2', $request->comment, $writtenPdf);
        $pdfHash = $timesheet->pdf_hash;

        AuditService::log(
            action: 'PR_OVERRIDE_APPROVED',
            tableName: 'pr_timesheets',
            recordId: $timesheet->id,
            oldValues: [
                'status' => 'rejected',
                'rejection_reason' => $originalReason,
            ],
            newValues: [
                'status' => 'approved',
                'overridden_by' => $user->id,
                'override_comment' => $request->comment,
                'pdf_hash' => $pdfHash,
            ],
            logType: 'warning',
            severity: 'critical'
        );

        Notification::create([
            'user_id' => $timesheet->user_id,
            'type' => 'TIMESHEET_OVERRIDE_APPROVED',
            'title' => 'Timesheet Approved (Director Override)',
            'message' => "Your timesheet for {$timesheet->month_year->format('F Y')} has been approved by the Director. Note: {$request->comment}",
            'reference_id' => $timesheet->id,
            'reference_type' => PRTimesheet::class,
            'action_url' => $this->signedPdfUrl($timesheet),
            'action_label' => 'View approved timesheet',
        ]);

        $this->notifyPayrollTeam($timesheet);

        return response()->json([
            'status' => 'success',
            'message' => 'Rejection overridden, timesheet approved.',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'level2_approver_id' => $timesheet->level2_approver_id,
                'level2_approved_at' => $timesheet->level2_approved_at,
                'pdf_url' => $this->signedPdfUrl($timesheet),
                'pdf_hash' => $pdfHash,
                'original_rejection_reason' => $originalReason,
            ],
        ], 200);
    }
}
