<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PSTimesheet;
use App\Models\TimesheetDetail;
use App\Models\Client;
use App\Models\ClientManager;
use App\Models\Project;
use App\Models\User;
use App\Models\Notification;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use App\Models\LeaveCalendar;
use App\Support\RoleCheck;
use App\Services\TimesheetLeaveService;
use App\Services\TimesheetRulesService;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PSTimesheetController extends Controller
{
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

            $base = [
                'work_date' => $e['work_date'] ?? null,
                'project_id' => ($e['project_id'] ?? '') === '' ? null : ($e['project_id'] ?? null),
                'task_description' => $e['task_description'] ?? null,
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

    /**
     * POST /api/v1/timesheet/ps/create
     * Create a new PS monthly timesheet
     */
    public function create(Request $request)
    {
        $user = Auth::user();

        // Validate user is PS employee
        if ($user->employee_type !== 'ps') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only Professional Services employees can create PS timesheets'
            ], 403);
        }

        if (!$user->client_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'No client assigned to your profile. Contact admin.'
            ], 400);
        }

        // Split rows by hour_category before validating
        $request->merge(['entries' => $this->normalizeEntries((array) $request->input('entries', []))]);

        $validator = Validator::make($request->all(), [
            'month_year' => 'required|date_format:Y-m-d',
            'entries' => 'required|array|min:1',
            'entries.*.work_date' => 'required|date',
            'entries.*.project_id' => 'nullable|integer|exists:projects,id',
            'entries.*.hours_worked' => 'required|numeric|min:0.5|max:24',
            'entries.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.weekend_holiday_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.task_description' => 'nullable|string|max:500',
            'entries.*.is_wfh' => 'nullable|boolean',
            'entries.*.is_overtime' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        $validator->after(function ($validation) use ($request) {
            foreach ($request->entries as $index => $entry) {
                if (empty($entry['project_id']) && ! preg_match('/^Other — [^|\s][^|]*(?: \| .*)?$/us', (string) ($entry['task_description'] ?? ''))) {
                    $validation->errors()->add("entries.{$index}.project_id", 'Select an assigned project or choose Other and enter its name.');
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $monthYear = Carbon::parse($request->month_year)->startOfMonth();

        // Check if timesheet already exists
        $existing = PSTimesheet::where('user_id', $user->id)
            ->where('month_year', $monthYear->format('Y-m-d'))
            ->first();

        if ($existing) {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet already exists for this month',
                'data' => ['timesheet_id' => $existing->id]
            ], 409);
        }

        foreach ($request->entries as $entry) {
            if (! Carbon::parse($entry['work_date'])->isSameMonth($monthYear)) {
                return response()->json(['status' => 'error', 'message' => 'Entry dates must fall within ' . $monthYear->format('F Y') . '.'], 422);
            }
        }

        // Month rules and integrity checks (future dates, assigned projects, daily cap)
        if ($closed = app(TimesheetRulesService::class)->closedReason($monthYear)) {
            return response()->json(['status' => 'error', 'message' => $closed], 422);
        }

        if ($monthYear->gt(now()->startOfMonth())) {
            return response()->json(['status' => 'error', 'message' => 'You cannot start a timesheet for a month that has not begun.'], 422);
        }

        if ($problems = app(TimesheetRulesService::class)->problems($user, (array) $request->entries)) {
            return response()->json([
                'status' => 'error',
                'message' => $problems[0],
                'errors' => ['entries' => $problems],
            ], 422);
        }

        // Check for leave day conflicts
        $leaveConflicts = [];
        foreach ($request->entries as $entry) {
            $workDate = $entry['work_date'];
            $leaveEntry = LeaveCalendar::where('user_id', $user->id)
                ->where('leave_date', $workDate)
                ->where(function ($q) {
                    $q->where('is_approved', true)
                      ->orWhere('is_pending_proof', true)
                      ->orWhere('is_unpaid_conversion', true);
                })
                ->first();

            if ($leaveEntry) {
                $leaveConflicts[] = [
                    'date' => $workDate,
                    'leave_type' => $leaveEntry->leave_type,
                    'is_pending_proof' => (bool) $leaveEntry->is_pending_proof,
                    'is_unpaid_conversion' => (bool) $leaveEntry->is_unpaid_conversion,
                ];
            }
        }

        if (!empty($leaveConflicts)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot add work hours on approved leave days',
                'conflicts' => $leaveConflicts,
            ], 422);
        }

        // Create timesheet
        $timesheet = PSTimesheet::create([
            'user_id' => $user->id,
            'month_year' => $monthYear->format('Y-m-d'),
            'status' => 'draft',
            'notes' => $request->notes,
        ]);

        // Create details and accumulate totals by hour_category
        $totalHours = 0;
        $totalWeekendHoliday = 0;
        foreach ($request->entries as $entry) {
            TimesheetDetail::create([
                'timesheet_parent_id' => $timesheet->id,
                'timesheet_parent_type' => PSTimesheet::class,
                'work_date' => $entry['work_date'],
                'project_id' => $entry['project_id'] ?? null,
                'hours_worked' => $entry['hours_worked'],
                'is_overtime' => (bool) ($entry['is_overtime'] ?? false),
                'hour_category' => $entry['hour_category'] ?? 'standard',
                'task_description' => $entry['task_description'] ?? null,
                'is_billable' => true,
                'is_wfh' => filter_var($entry['is_wfh'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);
            $totalHours += $entry['hours_worked'];
            if (($entry['hour_category'] ?? 'standard') === 'weekend_holiday') {
                $totalWeekendHoliday += $entry['hours_worked'];
            }
        }

        $timesheet->total_hours = $totalHours;
        $timesheet->total_weekend_holiday_hours = $totalWeekendHoliday;
        $timesheet->save();

        // Record approved leave days on the timesheet so the client copy shows them
        app(TimesheetLeaveService::class)->syncLeaveRows($timesheet, $user);

        // Audit log
        AuditService::log(
            action: 'PS_TIMESHEET_CREATED',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'total_hours' => $timesheet->total_hours,
                'total_weekend_holiday_hours' => $totalWeekendHoliday,
                'month_year' => $monthYear->format('Y-m-d'),
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'PS timesheet created successfully',
            'data' => [
                'timesheet' => $timesheet->load('details'),
                'total_hours' => $timesheet->total_hours,
                'total_weekend_holiday_hours' => $totalWeekendHoliday,
            ]
        ], 201);
    }

    /**
     * POST /api/v1/timesheet/ps/generate-template
     * Generate client-branded PDF timesheet template
     */
    public function generateTemplate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $timesheet = PSTimesheet::with(['details.project', 'user.client'])
            ->where('user_id', $user->id)
            ->findOrFail($request->timesheet_id);

        if (!in_array($timesheet->status, ['draft', 'template_generated'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot generate template for timesheet in current status',
                'current_status' => $timesheet->status
            ], 422);
        }

        $selection = \App\Services\TimesheetTemplateSelection::external($user, $timesheet, false);
        if ($selection['error']) {
            return response()->json(['status' => 'error', 'message' => $selection['error']], 422);
        }

        $client = $user->client;

        // Generate PDF
        $output = \App\Services\TimesheetPublication::render($selection, $timesheet, $user, $timesheet->details);
        if ($output === null) {
            $output = Pdf::loadView('pdf.ps-timesheet-template', [
                'timesheet' => $timesheet,
                'user' => $user,
                'client' => $client,
                'details' => $timesheet->details,
                'generated_at' => now()->format('d M Y H:i'),
            ])->output();
        }


        // Store PDF
        $filename = 'ps-timesheet-' . $user->id . '-' . $timesheet->month_year->format('Y-m') . '.pdf';
        $path = 'ps-timesheets/' . $filename;
        if (!Storage::disk('public')->put($path, $output)) {
            throw new \RuntimeException('Unable to store the client timesheet PDF.');
        }
        $pdfHash = hash('sha256', $output);

        // Update timesheet
        $timesheet->status = 'template_generated';
        $timesheet->template_generated_at = now();
        $timesheet->save();

        // Audit log
        AuditService::log(
            action: 'PS_TEMPLATE_GENERATED',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            newValues: ['selection' => array_intersect_key($selection['groups'][$client->id], array_flip(['client_id', 'template_id', 'published_revision'])), 'pdf_hash' => $pdfHash, 'template_generated_at' => now()->toIso8601String()]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Client template generated successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'template_generated_at' => $timesheet->template_generated_at,
                'download_url' => Storage::url($path),
                'pdf_hash' => $pdfHash,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/ps/download-template
     */
    public function downloadTemplate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $timesheet = PSTimesheet::where('user_id', Auth::id())
            ->findOrFail($request->timesheet_id);

        if ($timesheet->status === 'draft') {
            return response()->json([
                'status' => 'error',
                'message' => 'Please generate the template first'
            ], 422);
        }

        $filename = 'ps-timesheet-' . $timesheet->user_id . '-' . $timesheet->month_year->format('Y-m') . '.pdf';
        $path = 'ps-timesheets/' . $filename;

        if (!Storage::disk('public')->exists($path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Template file not found. Please regenerate.'
            ], 404);
        }

        return response()->download(
            Storage::disk('public')->path($path),
            $filename,
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * POST /api/v1/timesheet/ps/upload-signed
     */
    public function uploadSigned(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
            'signed_file' => 'required|file|mimes:pdf|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $timesheet = PSTimesheet::where('user_id', $user->id)
            ->findOrFail($request->timesheet_id);

        if ($timesheet->status !== 'template_generated') {
            return response()->json([
                'status' => 'error',
                'message' => 'Timesheet must be in template_generated status',
                'current_status' => $timesheet->status
            ], 422);
        }

        $selection = \App\Services\TimesheetTemplateSelection::external($user, $timesheet, true);
        if ($selection['error']) {
            return response()->json(['status' => 'error', 'message' => $selection['error']], 422);
        }

        $file = $request->file('signed_file');
        $filename = 'ps-timesheet-signed-' . $timesheet->id . '-' . time() . '.pdf';
        $path = $file->storeAs('ps-timesheets/signed', $filename, 'public');
        $fileHash = hash_file('sha256', $file->getRealPath());

        $timesheet->signed_pdf_path = $path;
        $timesheet->signed_pdf_hash = $fileHash;
        $timesheet->client_signature_date = now();
        $timesheet->status = 'external_signed';
        $timesheet->save();

        // Audit log
        AuditService::log(
            action: 'PS_SIGNED_UPLOADED',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'signed_pdf_hash' => $fileHash,
                'client_signature_date' => now()->toIso8601String()
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Signed timesheet uploaded successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'client_signature_date' => $timesheet->client_signature_date,
                'signed_pdf_hash' => $fileHash,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/ps/send-to-client
     */
    public function sendToClient(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
            'client_manager_email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $timesheet = PSTimesheet::where('user_id', $user->id)
            ->findOrFail($request->timesheet_id);

        if ($timesheet->status !== 'external_signed') {
            return response()->json([
                'status' => 'error',
                'message' => 'Signed timesheet must be uploaded first',
                'current_status' => $timesheet->status
            ], 422);
        }

        $selection = \App\Services\TimesheetTemplateSelection::external($user, $timesheet, true);
        if ($selection['error']) {
            return response()->json(['status' => 'error', 'message' => $selection['error']], 422);
        }

        $month = $timesheet->month_year->format('F Y');
        $signedPath = Storage::disk('public')->path((string) $timesheet->signed_pdf_path);

        if (! $timesheet->signed_pdf_path || ! is_file($signedPath)) {
            return response()->json([
                'status' => 'error',
                'message' => 'The signed PDF could not be found. Upload it again, then send.',
            ], 422);
        }

        if ($timesheet->signed_pdf_hash && !hash_equals($timesheet->signed_pdf_hash, hash_file('sha256', $signedPath))) {
            return response()->json(['status'=>'error', 'message'=>'The signed PDF failed its integrity check. Contact your administrator.'], 409);
        }

        try {

            $allowedEmails = ClientManager::where('client_id', $user->client_id)->pluck('email')
                ->push($user->client?->primary_contact_email)
                ->filter()
                ->map(fn ($e) => strtolower(trim($e)))
                ->unique();

            if (!$allowedEmails->contains(strtolower(trim($request->client_manager_email)))) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Select a registered client manager email for your assigned client.',
                ], 422);
            }

            Mail::to($request->client_manager_email)->send(new \App\Mail\BrandedMail(
                mailSubject: "Signed timesheet: {$user->full_name} ({$month})",
                heading: 'Signed timesheet',
                paragraphs: ["Please find attached the signed timesheet for {$user->full_name} for {$month}."],
                details: ['Employee' => (string) $user->full_name, 'Period' => (string) $month],
                greeting: 'Hello,',
                footnote: "Sent from the NKS Capital Employee Management System on behalf of {$user->full_name}. Reply to this email to reach them directly.",
                tone: 'info',
                preheader: "Signed timesheet for {$user->full_name}, {$month}",
                files: [[
                    'path' => $signedPath,
                    'as' => 'timesheet-' . str_replace(' ', '-', strtolower($month)) . '.pdf',
                    'mime' => 'application/pdf',
                ]],
                replyToAddress: $user->email ? ['email' => $user->email, 'name' => $user->full_name] : null,
            ));
        } catch (\Throwable $e) {
            report($e);

            AuditService::logError(
                action: 'PS_EMAIL_FAILED',
                tableName: 'ps_timesheets',
                recordId: $timesheet->id,
                errorMessage: $e->getMessage(),
                context: ['client_email' => $request->client_manager_email]
            );

            // Status is untouched, so the employee can fix the address and try again
            return response()->json([
                'status' => 'error',
                'message' => 'The email could not be sent. Check the address and try again. Your signed timesheet is still saved.',
            ], 502);
        }

        $timesheet->client_manager_email = $request->client_manager_email;
        $timesheet->client_emailed_at = now();
        $timesheet->status = 'submitted_to_client';
        $timesheet->save();

        // Copy to L2 for storage (directors and operational managers are the same tier)
        $directors = User::whereIn('role', ['director', 'operational_manager'])
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->get();

        foreach ($directors as $director) {
            Notification::create([
                'user_id' => $director->id,
                'type' => 'PS_TIMESHEET_STORED',
                'title' => 'PS Timesheet Stored',
                'message' => "PS timesheet for {$user->full_name} ({$month}) has been submitted and stored.",
                'reference_id' => $timesheet->id,
                'reference_type' => PSTimesheet::class,
                'is_read' => false,
            ]);
        }

        Notification::create([
            'user_id' => $user->id,
            'type' => 'PS_TIMESHEET_SENT',
            'title' => 'Timesheet Sent to Client',
            'message' => "Your signed timesheet for {$month} was emailed to {$request->client_manager_email}.",
            'reference_id' => $timesheet->id,
            'reference_type' => PSTimesheet::class,
        ]);

        // Audit log
        AuditService::log(
            action: 'PS_EMAILED_TO_CLIENT',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'client_email' => $request->client_manager_email,
                'emailed_at' => now()->toIso8601String(),
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet sent to client and stored for L2',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'client_emailed_at' => $timesheet->client_emailed_at,
                'client_email' => $timesheet->client_manager_email,
            ]
        ], 200);
    }

    /**
     * PUT /api/v1/timesheet/ps/save-draft
     * Editing after the template was generated resets it, so the client never signs stale hours.
     */
    public function saveDraft(Request $request)
    {
        $user = Auth::user();

        $request->merge(['entries' => $this->normalizeEntries((array) $request->input('entries', []))]);

        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
            'entries' => 'required|array|min:1',
            'entries.*.work_date' => 'required|date',
            'entries.*.project_id' => 'nullable|integer|exists:projects,id',
            'entries.*.hours_worked' => 'required|numeric|min:0.5|max:24',
            'entries.*.overtime_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.weekend_holiday_hours' => 'nullable|numeric|min:0|max:24',
            'entries.*.task_description' => 'nullable|string|max:500',
            'entries.*.is_wfh' => 'nullable|boolean',
            'entries.*.is_overtime' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ], [
            'entries.required' => 'Add at least one entry with hours.',
            'entries.min' => 'Add at least one entry with hours.',
            'entries.*.project_id.required' => 'Select a project for every row that has hours.',
            'entries.*.hours_worked.min' => 'Each entry needs at least 0.5 hours.',
        ]);

        $validator->after(function ($validation) use ($request) {
            foreach ($request->entries as $index => $entry) {
                if (empty($entry['project_id']) && ! preg_match('/^Other — [^|\s][^|]*(?: \| .*)?$/us', (string) ($entry['task_description'] ?? ''))) {
                    $validation->errors()->add("entries.{$index}.project_id", 'Select an assigned project or choose Other and enter its name.');
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $timesheet = PSTimesheet::where('user_id', $user->id)->findOrFail($request->timesheet_id);

        if (! in_array($timesheet->status, ['draft', 'template_generated'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'This timesheet is already with the client process. Recall it first to edit.',
                'current_status' => $timesheet->status,
            ], 422);
        }

        $month = Carbon::parse($timesheet->month_year)->startOfMonth();
        $entries = $request->input('entries');

        foreach ($entries as $entry) {
            if (! Carbon::parse($entry['work_date'])->isSameMonth($month)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Entry dates must fall within ' . $month->format('F Y') . '.',
                ], 422);
            }
        }

        if ($closed = app(TimesheetRulesService::class)->closedReason($month)) {
            return response()->json(['status' => 'error', 'message' => $closed], 422);
        }

        if ($problems = app(TimesheetRulesService::class)->problems($user, $entries)) {
            return response()->json([
                'status' => 'error',
                'message' => $problems[0],
                'errors' => ['entries' => $problems],
            ], 422);
        }

        $service = app(TimesheetLeaveService::class);
        $conflicts = $service->conflicts($user, $entries);

        if ($conflicts) {
            return response()->json([
                'status' => 'error',
                'message' => $service->conflictMessage($conflicts),
                'conflicts' => $conflicts,
            ], 422);
        }

        $templateReset = $timesheet->status === 'template_generated';
        $leaveDays = 0;

        DB::transaction(function () use ($timesheet, $entries, $request, $service, $user, $templateReset, &$leaveDays) {
            $timesheet->details()->where('entry_type', 'work')->delete();

            foreach ($entries as $entry) {
                $timesheet->details()->create([
                    'work_date' => $entry['work_date'],
                    'project_id' => $entry['project_id'] ?? null,
                    'hours_worked' => $entry['hours_worked'],
                    'is_overtime' => (bool) ($entry['is_overtime'] ?? false),
                    'hour_category' => $entry['hour_category'] ?? 'standard',
                    'task_description' => $entry['task_description'] ?? null,
                    'is_billable' => true,
                    'is_wfh' => (bool) ($entry['is_wfh'] ?? false),
                ]);
            }

            if ($request->has('notes')) {
                $timesheet->notes = $request->notes;
            }

            if ($templateReset) {
                $timesheet->status = 'draft';
                $timesheet->template_generated_at = null;
            }

            $timesheet->total_hours = (float) $timesheet->details()->where('entry_type', 'work')->sum('hours_worked');
            $timesheet->total_weekend_holiday_hours = (float) $timesheet->details()
                ->where('entry_type', 'work')->where('hour_category', 'weekend_holiday')->sum('hours_worked');
            $timesheet->save();

            $leaveDays = $service->syncLeaveRows($timesheet, $user);
        });

        AuditService::log(
            action: 'PS_DRAFT_SAVED',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            newValues: [
                'entries_count' => count($entries),
                'leave_days' => $leaveDays,
                'template_reset' => $templateReset,
            ],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Draft saved successfully',
            'data' => [
                'timesheet_id' => $timesheet->id,
                'status' => $timesheet->status,
                'total_hours' => $timesheet->total_hours,
                'total_weekend_holiday_hours' => $timesheet->total_weekend_holiday_hours,
                'leave_days' => $leaveDays,
                'template_reset' => $templateReset,
            ],
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/ps/{id}
     */
    public function show($id)
    {
        $user = Auth::user();
        $timesheet = PSTimesheet::with(['details.project', 'user.client', 'clientManager'])
            ->findOrFail($id);

        if ($user->id !== $timesheet->user_id && ! Access::canManageEmployee($user, $timesheet->user_id, 'timesheet')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to view this timesheet'
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'timesheet' => $timesheet,
                'total_hours' => $timesheet->total_hours,
                'total_weekend_holiday_hours' => $timesheet->total_weekend_holiday_hours,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/timesheet/ps/history
     */
    public function history(Request $request)
    {
        $user = Auth::user();
        $timesheets = PSTimesheet::with(['details.project'])
            ->where('user_id', $user->id)
            ->orderBy('month_year', 'desc')
            ->limit(12)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $timesheets->map(function($ts) {
                $hours = \App\Services\TimesheetPresentation::table($ts->details)['totals'];
                return [
                    'id' => $ts->id,
                    'month_year' => $ts->month_year->format('F Y'),
                    'status' => $ts->status,
                    'total_hours' => $hours['total'],
                    'total_regular_hours' => $hours['regular'],
                    'total_overtime_hours' => $hours['overtime'],
                    'total_weekend_holiday_hours' => $hours['weekend'],
                    'template_generated_at' => $ts->template_generated_at,
                    'client_signature_date' => $ts->client_signature_date,
                    'client_emailed_at' => $ts->client_emailed_at,
                    'client_manager_email' => $ts->client_manager_email,
                    'notes' => $ts->notes,
                ];
            })
        ], 200);
    }

    /**
     * POST /api/v1/timesheet/ps/recall
     */
    public function recall(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'timesheet_id' => 'required|exists:ps_timesheets,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $timesheet = PSTimesheet::where('user_id', $user->id)
            ->findOrFail($request->timesheet_id);

        if (!$timesheet->canRecall()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot recall timesheet in current status',
                'current_status' => $timesheet->status
            ], 422);
        }

        $oldValues = [
            'status' => $timesheet->status,
            'template_generated_at' => $timesheet->template_generated_at?->toIso8601String(),
            'client_signature_date' => $timesheet->client_signature_date?->toIso8601String(),
        ];

        $timesheet->status = 'draft';
        $timesheet->template_generated_at = null;
        $timesheet->client_signature_date = null;
        $timesheet->client_emailed_at = null;
        $timesheet->client_manager_email = null;
        $timesheet->signed_pdf_path = null;
        $timesheet->signed_pdf_hash = null;
        $timesheet->save();

        // Audit log
        AuditService::log(
            action: 'PS_TIMESHEET_RECALLED',
            tableName: 'ps_timesheets',
            recordId: $timesheet->id,
            oldValues: $oldValues,
            newValues: ['status' => 'draft']
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Timesheet recalled successfully',
            'data' => ['timesheet_id' => $timesheet->id, 'status' => $timesheet->status]
        ], 200);
    }
}