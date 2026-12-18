<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\RoleController;
use App\Http\Controllers\API\EmployeeTypeController;
use App\Http\Controllers\API\EmployeeController;
use App\Http\Controllers\API\ClientController;
use App\Http\Controllers\API\ClientTimesheetDraftController;
use App\Http\Controllers\API\ProjectController;
use App\Http\Controllers\API\HolidayController;
use App\Http\Controllers\API\PSTimesheetController;
use App\Http\Controllers\API\PRTimesheetController;
use App\Http\Controllers\API\TimesheetReportController;
use App\Http\Controllers\API\WorkflowController;
use App\Http\Controllers\API\LeaveController;
use App\Http\Controllers\API\LeaveConfigController;
use App\Http\Controllers\API\LeaveAttachmentController;
use App\Http\Controllers\API\AssetController;
use App\Http\Controllers\API\ContractController;
use App\Http\Controllers\API\RecruitmentController;
use App\Http\Controllers\API\OfferController;
use App\Http\Controllers\API\MeetingController;
use App\Http\Controllers\API\DelegationController;
use App\Http\Controllers\API\NotificationController;
use App\Http\Controllers\API\AuditController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\ReportController;
use App\Http\Controllers\API\IntegrationController;
use App\Http\Controllers\API\HealthController;
use App\Http\Controllers\API\DocumentController;
use App\Http\Controllers\API\SecurityController;
use App\Http\Controllers\API\SystemConfigController;
use App\Http\Controllers\API\QueueController;
use App\Http\Controllers\API\BackupController;
use App\Http\Controllers\API\AIController;
use App\Http\Controllers\API\SearchController;
use App\Http\Controllers\API\HalfDayController;
use App\Http\Controllers\API\LeaveReasonsController;
use App\Http\Controllers\API\SupportController;
use App\Http\Controllers\API\OnboardingController;
use App\Http\Controllers\API\EmployeeImportController;
use App\Http\Controllers\API\OvertimeController;
use App\Http\Controllers\API\TimesheetConfigController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/meeting/checkin/{secret}', function ($secret) {
    return redirect(config('app.frontend_url', '/') . '/meetings/checkin/' . $secret);
})->name('meeting.checkin.redirect');

/*
|--------------------------------------------------------------------------
| API Routes - M1: Authentication & RBAC
|--------------------------------------------------------------------------
*/

// No authentication required
Route::prefix('v1/auth')->group(function () {
    Route::middleware('throttle:api-login')->post('login', [AuthController::class, 'login']);
    Route::middleware('throttle:api-otp')->post('verify-otp', [AuthController::class, 'verifyOtp']);
    Route::middleware('throttle:api-otp')->post('resend-otp', [AuthController::class, 'resendOtp']);
    Route::middleware('throttle:api-qr')->post('qr/initiate', [AuthController::class, 'qrInitiate']);
    Route::middleware('throttle:api-qr')->get('qr/status/{challenge}', [AuthController::class, 'qrStatus']);
    Route::middleware('throttle:api-qr')->post('qr/cancel/{challenge}', [AuthController::class, 'qrCancel']);

    Route::post('password/forgot', [AuthController::class, 'forgotPassword']);
    Route::post('password/reset', [AuthController::class, 'resetPassword']);
});

// Authentication required
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    
    // Auth routes
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
        Route::get('permissions', [AuthController::class, 'permissions']);
        Route::post('qr/approve', [AuthController::class, 'qrApprove']);

        // 2FA routes (require password verification)
        Route::middleware(['password.confirm'])->group(function () {
            Route::post('2fa/enable', [AuthController::class, 'enable2FA']);
            Route::post('2fa/verify', [AuthController::class, 'verify2FA']);
            Route::post('2fa/disable', [AuthController::class, 'disable2FA']);
        });
    });

    // ========================================
    // M2: Employee Foundation & Configuration
    // ========================================

    // Employee Type & Service Type APIs
    Route::prefix('employee')->group(function () {
        Route::post('type/assign', [EmployeeTypeController::class, 'assignEmployeeType']);
        Route::get('type/{id}', [EmployeeTypeController::class, 'getEmployeeType']);
        Route::post('client/assign', [EmployeeController::class, 'assignClient']);
        Route::post('project/assign', [EmployeeController::class, 'assignProject']);
        Route::post('role/assign', [EmployeeController::class, 'assignRoleToUser'])->middleware('role:admin,super_admin');
    });

    // Admin only - Employee Type Management
    Route::prefix('admin')->middleware(['role:admin,super_admin'])->group(function () {
        // Employee Types
        Route::get('employee-type/list', [EmployeeTypeController::class, 'listEmployeeTypes']);
        Route::post('employee-type/create', [EmployeeTypeController::class, 'createEmployeeType']);
        Route::get('service-type/list', [EmployeeTypeController::class, 'listServiceTypes']);
        Route::post('workflow/assign', [EmployeeTypeController::class, 'assignWorkflow']);
        Route::put('employee-type/update/{id}', [EmployeeTypeController::class, 'updateEmployeeType']);
        Route::delete('employee-type/delete/{id}', [EmployeeTypeController::class, 'deleteEmployeeType']);
    });

    // Employee Management
    Route::prefix('employee')->middleware(['auth:sanctum'])->group(function () {
        Route::post('create', [EmployeeController::class, 'createEmployee'])->middleware('role:admin,super_admin');
        Route::get('profile/{id}', [EmployeeController::class, 'getProfile']);
        Route::put('update', [EmployeeController::class, 'updateProfile']);
        Route::put('update-full/{id}', [EmployeeController::class, 'updateFullProfile'])->middleware('role:admin,super_admin,director,operational_manager');
        Route::post('deactivate/{id}', [EmployeeController::class, 'deactivateEmployee'])->middleware('role:admin,super_admin');
        Route::get('offboarding-preview/{id}', [EmployeeController::class, 'offboardingPreview'])->middleware('role:admin,super_admin')->whereNumber('id');
        Route::post('resend-welcome/{id}', [EmployeeController::class, 'resendWelcome'])->middleware('role:admin,super_admin')->whereNumber('id');
        Route::post('reactivate/{id}', [EmployeeController::class, 'reactivateEmployee']);
        Route::post('upload-photo', [EmployeeController::class, 'uploadPhoto']);
        Route::get('list', [EmployeeController::class, 'listEmployees']);
        Route::get('history/{id}', [EmployeeController::class, 'getHistory']);
        Route::get('show/{id}', [EmployeeController::class, 'showProfile']);
        Route::put('roles/{id}', [EmployeeController::class, 'updateRoles'])->whereNumber('id');
        Route::post('request-update', [EmployeeController::class, 'requestProfileUpdate']);
    });

    // ========================================
    // M3: Client & Project Management
    // ========================================

    // Client Management
    Route::prefix('client')->group(function () {
        Route::get('list', [ClientController::class, 'listClients']);
        Route::post('create', [ClientController::class, 'createClient']);
        Route::put('update/{id}', [ClientController::class, 'updateClient'])->whereNumber('id');
        Route::post('deactivate/{id}', [ClientController::class, 'deactivateClient'])->whereNumber('id');
        Route::post('manager/add', [ClientController::class, 'addClientManager']);
        Route::get('manager/list/{clientId}', [ClientController::class, 'listClientManagers'])->whereNumber('clientId');
        Route::get('{clientId}/timesheet-draft', [ClientTimesheetDraftController::class, 'show'])->whereNumber('clientId');
        Route::put('{clientId}/timesheet-draft', [ClientTimesheetDraftController::class, 'save'])
            ->whereNumber('clientId')->middleware('throttle:10,1');
        Route::get('template/list', [ClientController::class, 'listTemplates']);
        Route::post('template/upload', [ClientController::class, 'uploadClientTemplate']);
        // Template update: PUT for normal updates, POST for multipart file uploads
        Route::put('template/update/{id}', [ClientController::class, 'updateClientTemplate'])->whereNumber('id');
        Route::post('template/update/{id}', [ClientController::class, 'updateClientTemplate'])->whereNumber('id');
        Route::get('template/{clientId}', [ClientController::class, 'getClientTemplate'])->whereNumber('clientId');
    });

    // Project Management
    Route::prefix('project')->group(function () {
        Route::get('list', [ProjectController::class, 'listProjects']);
        Route::get('list/assigned', [ProjectController::class, 'listAssignedProjects']);
        Route::get('requests', [ProjectController::class, 'listRequests']);
        Route::post('request-change', [ProjectController::class, 'requestChange']);
        Route::get('hours/{id}', [ProjectController::class, 'getProjectHours'])->whereNumber('id');
        Route::get('{id}', [ProjectController::class, 'getProject'])->whereNumber('id');
        Route::post('create', [ProjectController::class, 'createProject']);
        Route::put('update/{id}', [ProjectController::class, 'updateProject'])->whereNumber('id');
        Route::post('archive/{id}', [ProjectController::class, 'archiveProject'])->whereNumber('id');
        Route::post('assign-employee', [ProjectController::class, 'assignEmployee']);
        Route::post('remove-employee', [ProjectController::class, 'removeEmployee']);
        Route::post('assign-manager', [ProjectController::class, 'assignProjectManager']);
    });

    // ========================================
    // M4: PS & PR Timesheet Core Workflows
    // ========================================

    // PS Timesheet Routes
    // Public holidays (statutory are computed; admins add company closure days)
    Route::get('holidays', [HolidayController::class, 'index']);
    Route::post('holidays', [HolidayController::class, 'store'])->middleware('role:admin,super_admin,director');
    Route::delete('holidays/{id}', [HolidayController::class, 'destroy'])->middleware('role:admin,super_admin,director');

    Route::prefix('timesheet/ps')->group(function () {
        Route::put('save-draft', [PSTimesheetController::class, 'saveDraft']);
        Route::post('create', [PSTimesheetController::class, 'create']);
        Route::post('generate-template', [PSTimesheetController::class, 'generateTemplate']);
        Route::get('download-template', [PSTimesheetController::class, 'downloadTemplate']);
        Route::post('upload-signed', [PSTimesheetController::class, 'uploadSigned']);
        Route::post('send-to-client', [PSTimesheetController::class, 'sendToClient']);
        Route::post('recall', [PSTimesheetController::class, 'recall']);
        Route::get('history', [PSTimesheetController::class, 'history']);
        Route::get('{id}', [PSTimesheetController::class, 'show']);
    });

    // PR Timesheet Routes
    Route::prefix('timesheet/pr')->group(function () {
        Route::post('create', [PRTimesheetController::class, 'create']);
        Route::put('save-draft', [PRTimesheetController::class, 'saveDraft']);
        Route::post('submit', [PRTimesheetController::class, 'submit']);
        Route::post('approve/l1', [PRTimesheetController::class, 'approveL1']);
        Route::post('reject/l1', [PRTimesheetController::class, 'rejectL1']);
        Route::post('approve/l2', [PRTimesheetController::class, 'approveL2']);
        Route::post('reject/l2', [PRTimesheetController::class, 'rejectL2']);
        Route::post('override/l2', [PRTimesheetController::class, 'overrideL2']);
        Route::post('recall', [PRTimesheetController::class, 'recall']);
        Route::get('pending/l1', [PRTimesheetController::class, 'pendingL1']);
        Route::get('pending/l2', [PRTimesheetController::class, 'pendingL2']);
        Route::get('list', [PRTimesheetController::class, 'list']);
        Route::get('history', [PRTimesheetController::class, 'history']);
        Route::get('{id}', [PRTimesheetController::class, 'show']);
    });

    Route::prefix('timesheet/overtime')->group(function () {
        Route::get('my', [OvertimeController::class, 'my']);
        Route::post('request', [OvertimeController::class, 'requestOvertime']);
        Route::post('cancel/{id}', [OvertimeController::class, 'cancel'])->whereNumber('id');
        Route::get('team', [OvertimeController::class, 'team']);
        Route::post('approve', [OvertimeController::class, 'approve']);
        Route::post('reject', [OvertimeController::class, 'reject']);
        Route::post('grant', [OvertimeController::class, 'grant']);
        Route::post('revoke/{id}', [OvertimeController::class, 'revoke'])->whereNumber('id');
    });

    Route::prefix('admin/timesheet-config')->group(function () {
        Route::get('', [TimesheetConfigController::class, 'index']);
        Route::post('create', [TimesheetConfigController::class, 'store']);
        Route::put('update', [TimesheetConfigController::class, 'update']);
        Route::post('assign-employee', [TimesheetConfigController::class, 'assignEmployee']);
    });
    
    // ========================================
    // M5: Timesheet Reporting & Payroll Integration
    // ========================================

    // Timesheet Reports
    Route::prefix('timesheet')->group(function () {
        // PR Payroll Export
        Route::get('pr/export/payroll', [TimesheetReportController::class, 'exportPayroll']);
        Route::get('pr/report/monthly', [TimesheetReportController::class, 'monthlyReport']);
        
        // History (Manager/Director/Admin)
        Route::get('report/ps-history', [TimesheetReportController::class, 'psHistory']);
        Route::get('report/pr-history', [TimesheetReportController::class, 'prHistory']);
        
        // Reports
        Route::get('report/compliance', [TimesheetReportController::class, 'complianceReport']);
        Route::get('report/department', [TimesheetReportController::class, 'departmentReport']);
        
        // Export endpoints
        Route::post('report/export/excel', [TimesheetReportController::class, 'exportExcel']);
        Route::post('report/export/pdf', [TimesheetReportController::class, 'exportPdf']);
    });

    // Workflow Management (Admin/Director)
    Route::prefix('admin/workflow')->middleware(['role:admin,super_admin,director'])->group(function () {
        Route::get('rules', [WorkflowController::class, 'getRules']);
        Route::get('{type}', [WorkflowController::class, 'getWorkflow']);
        Route::post('config', [WorkflowController::class, 'configureWorkflow']);
        Route::post('assign', [WorkflowController::class, 'assignWorkflow']);
        Route::post('test/{employeeId}', [WorkflowController::class, 'testWorkflow']);
        Route::put('update/{id}', [WorkflowController::class, 'updateWorkflow']);
    });

    // ========================================
    // M6: Leave Management
    // ========================================

    // Leave Routes (all authenticated users)
    Route::prefix('leave')->group(function () {
        Route::post('apply', [LeaveController::class, 'apply']);
        Route::get('balance', [LeaveController::class, 'balance']);
        Route::get('history', [LeaveController::class, 'history']);
        Route::get('calendar', [LeaveController::class, 'calendar']);
        Route::get('my-days', [LeaveController::class, 'myCalendar']);
        Route::get('conflicts/{dateRange}', [LeaveController::class, 'conflicts']);
        
        // Approval actions (Manager/Director)
        Route::middleware(['role:manager,director,admin,super_admin'])->group(function () {
            Route::get('pending', [LeaveController::class, 'pending']);
            Route::post('{id}/acknowledge', [LeaveController::class, 'acknowledge'])->whereNumber('id');
            Route::post('approve', [LeaveController::class, 'approve']);
            Route::post('reject', [LeaveController::class, 'reject']);
            Route::post('hold', [LeaveController::class, 'hold']);
            Route::post('partial-approve', [LeaveController::class, 'partialApprove']);
            Route::get('team-report', [LeaveController::class, 'teamReport']);
        });

        // Attachment / proof endpoints
        Route::post('{leaveRequestId}/upload-attachment', [LeaveAttachmentController::class, 'upload']);
        Route::post('{leaveRequestId}/approve-proof', [LeaveAttachmentController::class, 'approveProof'])
            ->middleware(['role:manager,director,admin,super_admin']);
        Route::get('{leaveRequestId}/proof-status', [LeaveAttachmentController::class, 'status']);
        Route::get('{leaveRequestId}/attachment', [LeaveAttachmentController::class, 'download']);
        
        // Admin/Director only
        Route::middleware(['role:admin,director,super_admin'])->group(function () {
            Route::post('balance/adjust', [LeaveController::class, 'adjustBalance']);
        });
        
        // Employee cancel
        Route::post('cancel', [LeaveController::class, 'cancel']);
    });

    // Leave Configuration (Super Admin & Director ONLY)
    Route::prefix('admin/leave-config')->group(function () {
        Route::get('', [LeaveConfigController::class, 'index'])->middleware('role:super_admin,director,admin,manager');
        Route::put('update', [LeaveConfigController::class, 'update'])->middleware('role:super_admin,director,admin');
        Route::post('reset-employee/{userId}', [LeaveConfigController::class, 'resetEmployee'])->middleware('role:super_admin,director,admin,manager');
        Route::post('accrual-rate', [LeaveConfigController::class, 'updateAccrualRate'])->middleware('role:super_admin,director');
        Route::put('entitlements', [LeaveConfigController::class, 'updateEntitlements'])->middleware('role:super_admin,director');
    });

    // ========================================
    // M7: Asset Tracking
    // ========================================
    Route::prefix('asset')->group(function () {
        Route::post('mark-lost/{id}', [AssetController::class, 'markLost'])->middleware('role:admin,super_admin,director')->whereNumber('id');
        Route::post('repair-status/{id}', [AssetController::class, 'repairStatus'])->middleware('role:admin,super_admin,director')->whereNumber('id');
        Route::post('register', [AssetController::class, 'register']);
        Route::post('loan', [AssetController::class, 'loan']);
        Route::post('return', [AssetController::class, 'returnAsset']);
        Route::get('overdue', [AssetController::class, 'overdue']);
        Route::get('track', [AssetController::class, 'track']);
        Route::post('repair/request', [AssetController::class, 'requestRepair']);
        Route::get('history/{assetId}', [AssetController::class, 'history']);
        Route::get('report', [AssetController::class, 'report']);
        Route::get('list', [AssetController::class, 'listAssets']);
        Route::put('update/{id}', [AssetController::class, 'updateAsset'])->whereNumber('id');
        Route::post('retire/{id}', [AssetController::class, 'retireAsset'])->whereNumber('id');
    });

    // ========================================
    // M7(Extended): Contract Management
    // ========================================
    Route::prefix('contract')->group(function () {
        Route::post('upload', [ContractController::class, 'upload']);
        Route::get('view/{id}', [ContractController::class, 'view']);
        Route::get('download/{id}', [ContractController::class, 'download']);
        Route::post('renew', [ContractController::class, 'renew']);
        Route::post('status/update', [ContractController::class, 'updateStatus']);
        Route::post('sign/{id}', [ContractController::class, 'sign']);
        Route::get('expiring', [ContractController::class, 'expiring']);
        Route::get('list', [ContractController::class, 'listContracts']);
        Route::get('history/{userId}', [ContractController::class, 'history']);
        Route::delete('delete/{id}', [ContractController::class, 'destroy']);
    });

    // ========================================
    // M8: Recruitment - Requisitions, Candidates, Interviews
    // ========================================
    Route::prefix('recruitment')->group(function () {
        // Requisitions
        Route::get('requisition/list', [RecruitmentController::class, 'listRequisitions']);
        Route::post('requisition/create', [RecruitmentController::class, 'createRequisition']);
        Route::post('requisition/approve', [RecruitmentController::class, 'approveRequisition']);
        Route::put('requisition/update/{id}', [RecruitmentController::class, 'updateRequisition']);
        Route::get('requisition/{id}', [RecruitmentController::class, 'showRequisition'])->whereNumber('id');

        // Candidates
        Route::get('candidate/list', [RecruitmentController::class, 'listCandidates']);
        Route::post('candidate/add', [RecruitmentController::class, 'addCandidate']);
        Route::post('candidate/parse-resume', [RecruitmentController::class, 'parseResume']);
        Route::post('candidate/reject', [RecruitmentController::class, 'rejectCandidate']);
        Route::put('candidate/stage', [RecruitmentController::class, 'advanceStage']);
        Route::get('candidate/{id}', [RecruitmentController::class, 'showCandidate'])->whereNumber('id');

        // Interviews
        Route::get('interview/list', [RecruitmentController::class, 'listInterviews']);
        Route::get('interview/calendar', [RecruitmentController::class, 'interviewCalendar']);
        Route::get('interview/{id}', [RecruitmentController::class, 'showInterview']);
        Route::post('interview/schedule', [RecruitmentController::class, 'scheduleInterview']);
        Route::post('interview/feedback', [RecruitmentController::class, 'submitFeedback']);
        Route::post('interview/cancel/{id}', [RecruitmentController::class, 'cancelInterview']);
        Route::put('interview/reschedule/{id}', [RecruitmentController::class, 'rescheduleInterview']);

        // ========================================
        // M9: Recruitment - Offers, Conversion, & Analytics
        // ========================================
        // Offers
        Route::post('offer/generate', [OfferController::class, 'generate']);
        Route::get('offer/list', [OfferController::class, 'listOffers']);
        Route::post('offer/withdraw', [OfferController::class, 'withdraw']);
        Route::get('offer/{id}', [OfferController::class, 'show']);
        Route::post('offer/accept', [OfferController::class, 'accept']);
        Route::post('offer/decline', [OfferController::class, 'decline']);
        Route::post('offer/send-email', [OfferController::class, 'sendEmail']);
        Route::post('convert-to-employee', [OfferController::class, 'convertToEmployee']);

        // Analytics
        Route::get('metrics', [OfferController::class, 'metrics']);
        Route::get('report', [OfferController::class, 'report']);
    });

    // ========================================
    // M10: Meeting & Attendance
    // ========================================
    Route::prefix('meeting')->group(function () {
        Route::post('schedule', [MeetingController::class, 'schedule']);
        Route::get('list', [MeetingController::class, 'list']);
        Route::get('qr/{meetingId}', [MeetingController::class, 'qr']);
        Route::get('ical/{meetingId}', [MeetingController::class, 'ical']);
        Route::middleware('throttle:meeting-checkin')->post('checkin', [MeetingController::class, 'checkin']);
        Route::post('override', [MeetingController::class, 'override']);
        Route::post('cancel/{id}', [MeetingController::class, 'cancel']);
        Route::put('update/{id}', [MeetingController::class, 'update']);
        Route::get('attendance/{meetingId}', [MeetingController::class, 'attendance']);
        Route::get('late-report', [MeetingController::class, 'lateReport']);
    });

    // ========================================
    // M10: Delegation
    // ========================================
    Route::prefix('admin/delegation')->group(function () {
        Route::get('list', [DelegationController::class, 'list']);
        Route::get('{id}', [DelegationController::class, 'show']);
        Route::post('create', [DelegationController::class, 'create']);
        Route::put('update/{id}', [DelegationController::class, 'update']);
        Route::post('activate/{id}', [DelegationController::class, 'activate']);
        Route::post('revoke', [DelegationController::class, 'revoke']);
    });

    // ========================================
    // M11: Notifications
    // ========================================
    Route::prefix('notifications')->group(function () {
        Route::get('list', [NotificationController::class, 'list']);
        Route::get('unread/count', [NotificationController::class, 'unreadCount']);
        Route::post('mark-read', [NotificationController::class, 'markRead']);
        Route::post('mark-all-read', [NotificationController::class, 'markAllRead']);
        Route::delete('delete/{id}', [NotificationController::class, 'delete']);
        Route::get('preferences', [NotificationController::class, 'preferences']);
        Route::put('preferences/update', [NotificationController::class, 'updatePreferences']);
        Route::post('send-email', [NotificationController::class, 'sendEmail'])
            ->middleware(['role:admin,super_admin,director']);
    });

    // ========================================
    // M11: Audit & Compliance
    // ========================================
    Route::prefix('admin/audit')->middleware(['role:admin,super_admin,director'])->group(function () {
        Route::post('search', [AuditController::class, 'search']);
        Route::get('export', [AuditController::class, 'export']);
        Route::get('verify-chain', [AuditController::class, 'verifyChain']);
        Route::get('report', [AuditController::class, 'report']);
        Route::get('user/{userId}', [AuditController::class, 'userAudit']);
        Route::get('table/{tableName}', [AuditController::class, 'tableAudit']);
        Route::post('verify-chain/refresh', [AuditController::class, 'verifyChainRefresh']);
    });

    // ========================================
    // M12: Dashboards
    // ========================================
    Route::prefix('dashboard')->group(function () {
        Route::get('employee/ps', [DashboardController::class, 'employeePS']);
        Route::get('employee/pr', [DashboardController::class, 'employeePR']);
        Route::get('manager', [DashboardController::class, 'manager']);
        Route::get('director', [DashboardController::class, 'director']);
        Route::get('admin', [DashboardController::class, 'admin']);
        Route::get('recruiter', [DashboardController::class, 'recruiter']);
        Route::get('websocket/token', [DashboardController::class, 'websocketToken']);
        Route::get('recent-activity', [DashboardController::class, 'recentActivity']);
        Route::get('pending-counts', [DashboardController::class, 'pendingCounts']);
    });

    // ========================================
    // M12: Reports
    // ========================================
    Route::prefix('reports')->group(function () {
        Route::get('employee/ps/timesheet', [ReportController::class, 'employeePSTimesheet']);
        Route::get('employee/pr/timesheet', [ReportController::class, 'employeePRTimesheet']);
        Route::get('manager/team-performance', [ReportController::class, 'teamPerformance']);
        Route::get('director/company-kpi', [ReportController::class, 'companyKpi']);
        Route::get('director/financial', [ReportController::class, 'financial']);
        Route::get('admin/system-usage', [ReportController::class, 'systemUsage']);
        Route::get('recruitment/pipeline', [ReportController::class, 'recruitmentPipeline']);
        Route::get('compliance/audit', [ReportController::class, 'complianceAudit']);
        Route::get('export/excel', [ReportController::class, 'exportExcel']);
        Route::get('export/pdf', [ReportController::class, 'exportPdf']);
    });

    // ========================================
    // M13: Integrations
    // ========================================
    Route::prefix('integrations')->group(function () {
        // Webhooks (Admin/Director)
        Route::get('webhook/list', [IntegrationController::class, 'webhookList']);
        Route::get('webhook/logs', [IntegrationController::class, 'webhookLogs']);
        Route::post('webhook/register', [IntegrationController::class, 'webhookRegister']);
        Route::post('webhook/test/{id}', [IntegrationController::class, 'webhookTest']);
        Route::post('webhook/retry/{id}', [IntegrationController::class, 'webhookRetry']);
        Route::delete('webhook/delete/{id}', [IntegrationController::class, 'webhookDelete']);

        // Calendar (User)
        Route::get('calendar/connect', [IntegrationController::class, 'calendarConnect']);
        Route::post('calendar/sync', [IntegrationController::class, 'calendarSync']);

        // Payroll (Admin/Director)
        Route::post('payroll/export', [IntegrationController::class, 'payrollExport']);
    });

    // ========================================
    // M13: Health & Production
    // ========================================
    Route::prefix('admin')->group(function () {
        Route::get('health', [HealthController::class, 'check']);
        Route::get('queue/stats', [HealthController::class, 'queueStats']);
        Route::post('backup/trigger', [HealthController::class, 'triggerBackup']);

        // System configurations
        Route::get('system-config', [SystemConfigController::class, 'index']);
        Route::put('system-config/update', [SystemConfigController::class, 'update']);
        Route::post('system-config/verify-password', [SystemConfigController::class, 'verifyPassword']);
        Route::delete('system-config/delete/{key}', [SystemConfigController::class, 'destroy']);
    
        // Queue management
        Route::get('queue/pending', [QueueController::class, 'pending']);
        Route::get('queue/failed', [QueueController::class, 'failed']);
        Route::post('queue/failed/retry-all', [QueueController::class, 'retryAllFailed']);
        Route::post('queue/failed/flush', [QueueController::class, 'flushFailed']);
        Route::post('queue/pending/flush', [QueueController::class, 'flushPending']);
        Route::post('queue/failed/retry/{id}', [QueueController::class, 'retryFailed'])->whereNumber('id');
        Route::post('queue/failed/forget/{id}', [QueueController::class, 'forgetFailed'])->whereNumber('id');

        // Backup management
        Route::get('backup/list', [BackupController::class, 'index']);
        Route::get('backup/download/{filename}', [BackupController::class, 'download'])->where('filename', '[a-z0-9-]+\.(sql|sqlite|phpdump)');
        Route::delete('backup/delete/{filename}', [BackupController::class, 'destroy'])->where('filename', '[a-z0-9-]+\.(sql|sqlite|phpdump)');
        Route::post('backup/restore/{filename}', [BackupController::class, 'restore'])->where('filename', '[a-z0-9-]+\.(sql|sqlite)');
    });

    Route::prefix('documents')->group(function () {
        Route::get('list', [DocumentController::class, 'list']);
        Route::post('upload', [DocumentController::class, 'upload']);
        Route::post('summarize', [DocumentController::class, 'summarize']);
    });

    Route::prefix('security')->group(function () {
        Route::get('sessions', [SecurityController::class, 'sessions']);
        Route::get('password-info', [SecurityController::class, 'passwordInfo']);
        Route::get('activity', [SecurityController::class, 'activity']);
        Route::post('password/change', [SecurityController::class, 'changePassword']);
        Route::post('2fa/enable', [SecurityController::class, 'enableTwoFactor']);
        Route::post('2fa/verify', [SecurityController::class, 'verifyTwoFactor']);
        Route::post('2fa/disable', [SecurityController::class, 'disableTwoFactor']);
        Route::post('otp/send', [SecurityController::class, 'sendOtp']);
        Route::get('passkeys', [SecurityController::class, 'passkeys']);
        Route::put('passkeys/{id}', [SecurityController::class, 'renamePasskey'])->whereNumber('id');
        Route::delete('passkeys/{id}', [SecurityController::class, 'deletePasskey'])->whereNumber('id');
    });

    Route::prefix('leave/reasons')->group(function () {
        Route::get('{type}', [LeaveReasonsController::class, 'forType']);
    });

    Route::prefix('admin')->middleware(['role:admin,super_admin,director'])->group(function () {
        Route::get('leave-reasons', [LeaveReasonsController::class, 'index']);
        Route::post('leave-reasons', [LeaveReasonsController::class, 'store']);
        Route::put('leave-reasons/{id}', [LeaveReasonsController::class, 'update']);
        Route::delete('leave-reasons/{id}', [LeaveReasonsController::class, 'destroy']);
    });

    Route::prefix('half-day')->group(function () {
        Route::post('request', [HalfDayController::class, 'request']);
        Route::get('mine', [HalfDayController::class, 'mine']);
        Route::get('pending', [HalfDayController::class, 'pending']);
        Route::post('{id}/respond', [HalfDayController::class, 'respond']);
    });

    Route::prefix('ai')->middleware(['throttle:30,1'])->group(function () {
        Route::post('refine-leave-reason', [AIController::class, 'refineLeaveReason']);
        Route::post('suggest-timesheet-entry', [AIController::class, 'suggestTimesheetEntry']);
        Route::post('autofill-timesheet', [AIController::class, 'autofillTimesheet']);
        Route::post('describe-issue', [AIController::class, 'describeIssue']);
    });

    Route::get('search', [SearchController::class, 'search']);

    Route::prefix('admin/support')->middleware(['role:admin,super_admin'])->group(function () {
        Route::post('search', [SupportController::class, 'search']);
        Route::get('users/{id}', [SupportController::class, 'userDetail'])->whereNumber('id');
        Route::post('users/{id}/force-logout', [SupportController::class, 'forceLogout'])->whereNumber('id');
        Route::post('users/{id}/reset-2fa', [SupportController::class, 'reset2fa'])->whereNumber('id');
        Route::post('users/{id}/employee-number', [SupportController::class, 'updateEmployeeNumber'])->whereNumber('id');
        Route::post('users/{id}/relink', [SupportController::class, 'relink'])->whereNumber('id');
        Route::post('users/{id}/impersonate', [SupportController::class, 'impersonate'])->whereNumber('id');
        Route::post('users/{id}/assign-company-email', [SupportController::class, 'assignCompanyEmail'])->whereNumber('id');
    });

    Route::prefix('employee/{userId}/onboarding')->whereNumber('userId')->group(function () {
        Route::get('/', [OnboardingController::class, 'show']);
        Route::put('/', [OnboardingController::class, 'update']);
    });

    Route::prefix('admin/employee-import')->middleware(['role:admin,super_admin'])->group(function () {
        Route::get('template', [EmployeeImportController::class, 'template']);
        Route::post('preview', [EmployeeImportController::class, 'preview']);
        Route::post('import', [EmployeeImportController::class, 'import']);
    });

    // Role management - Admin only
    Route::prefix('admin/roles')
        ->middleware(['role:admin,super_admin'])
        ->group(function () {
            Route::post('create', [RoleController::class, 'createRole']);
            Route::get('list', [RoleController::class, 'listRoles']);
            Route::put('update/{id}', [RoleController::class, 'updateRole']);
            Route::delete('delete/{id}', [RoleController::class, 'deleteRole']);
            Route::post('assign/{userId}', [RoleController::class, 'assignRole']);
            Route::post('remove/{userId}', [RoleController::class, 'removeRole']);
            Route::get('permissions/{roleId}', [RoleController::class, 'getRolePermissions']);
            Route::post('permissions/assign', [RoleController::class, 'assignPermission']);
        });
});

// Payroll webhook (external system) - no auth, separate group
Route::prefix('v1')->group(function () {
    Route::middleware('throttle:api-payroll-webhook')
        ->post('integrations/payroll/webhook', [IntegrationController::class, 'payrollWebhook']);
}); 