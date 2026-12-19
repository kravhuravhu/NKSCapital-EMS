<?php

use Illuminate\Support\Facades\Route;
use App\Livewire\Shared\SmokeTest;
use App\Livewire\Employee\Dashboard as EmployeeDashboard;
use App\Livewire\Manager\Dashboard  as ManagerDashboard;
use App\Livewire\Director\Dashboard as DirectorDashboard;
use App\Livewire\Admin\Dashboard    as AdminDashboard;
use App\Livewire\Recruiter\Dashboard as RecruiterDashboard;
use App\Livewire\Employee\Timesheet;
use App\Livewire\Employee\Leave;
use App\Livewire\Employee\Assets;
use App\Livewire\Employee\Documents;
use App\Http\Controllers\API\DocumentController;
use App\Http\Controllers\API\PRTimesheetController;
use App\Livewire\Employee\Projects;
use App\Livewire\Employee\Profile;
use App\Livewire\Employee\Security;
use App\Livewire\Employee\Notifications;
use App\Livewire\Manager\PendingL1;
use App\Livewire\Manager\TeamTimesheets;
use App\Livewire\Manager\PendingLeave;
use App\Livewire\Manager\TeamCalendar;
use App\Livewire\Manager\TeamAssets;
use App\Livewire\Manager\Meetings;
use App\Livewire\Manager\TeamReports;
use App\Livewire\Manager\Projects as ManagerProjects;
use App\Livewire\Director\PendingL2;
use App\Livewire\Director\AuditLog;
use App\Livewire\Director\Delegations;
use App\Livewire\Director\PayrollExport;
use App\Livewire\Director\CompanyReports;
use App\Livewire\Director\OverrideApprovals;
use App\Livewire\Director\LeaveConfigPage;
use App\Livewire\Admin\EmployeeManagement;
use App\Livewire\Admin\EmployeeTypes;
use App\Livewire\Admin\Roles;
use App\Livewire\Admin\Clients;
use App\Http\Controllers\TimesheetDesignerController;
use App\Livewire\Admin\ClientTemplates;
use App\Livewire\Admin\Projects as AdminProjects;
use App\Livewire\Admin\AssetManagement;
use App\Livewire\Admin\ContractManagement;
use App\Livewire\Admin\SystemConfig;
use App\Livewire\Admin\QueueMonitor;
use App\Livewire\Admin\BackupRestore;
use App\Livewire\Recruiter\Requisitions;
use App\Livewire\Recruiter\Candidates;
use App\Livewire\Recruiter\Pipeline;
use App\Livewire\Recruiter\Interviews;
use App\Livewire\Recruiter\Offers;
use App\Livewire\Recruiter\Reports;
use App\Livewire\Recruiter\ConvertToEmployee;
use App\Livewire\Manager\HalfDayNotices;
use App\Livewire\Admin\LeaveReasons;
use App\Livewire\Employee\TimesheetHistory;
use App\Support\RouteRole;
use App\Support\HttpStatus;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\QrLandingController;
use App\Livewire\Admin\SupportConsole;
use App\Livewire\Admin\ImportEmployees;
use App\Models\Meeting;
use App\Services\MeetingService;
use App\Livewire\Director\TimesheetConfigPage;
use App\Livewire\Manager\OvertimeApprovals;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('portal.dashboard')
        : redirect()->route('login');
});

Route::get('/auth/qr/{challenge}', QrLandingController::class)->name('auth.qr.landing');

Route::middleware(['auth'])->get('/dashboard', function () {
    return redirect()->route('portal.dashboard');
})->name('dashboard');

Route::middleware(['auth'])->prefix('portal/documents')->name('portal.documents.')->group(function () {
    Route::get('/{type}/{id}', [DocumentController::class, 'stream'])
        ->where('type', 'document|contract')
        ->name('stream');
});

Route::middleware(['auth', 'api.token', '2fa.enrolled'])->get('/meetings/checkin/{secret}', function (string $secret) {
    $meeting = Meeting::where('qr_code_secret', $secret)->firstOrFail();
    $service = app(MeetingService::class);

    try {
        $service->checkIn($meeting, auth()->user(), 'qr_code_scan');
        return redirect()->route('portal.employee.dashboard')->with('flash', "Checked in to {$meeting->title}.");
    } catch (\RuntimeException $e) {
        return redirect()->route('portal.employee.dashboard')->with('error', $e->getMessage());
    }
})->name('meeting.checkin.perform');

Route::middleware(['auth', 'api.token', '2fa.enrolled'])->prefix('portal')->name('portal.')->group(function () {
    Route::get('leave/{leaveRequestId}/attachment', [\App\Http\Controllers\API\LeaveAttachmentController::class, 'download'])
        ->whereNumber('leaveRequestId')->name('leave.attachment');

    Route::get('/timesheets/pr/{timesheet}/approved-pdf', [PRTimesheetController::class, 'approvedPdf'])
        ->whereNumber('timesheet')
        ->name('timesheets.approved-pdf');


    Route::get('/dashboard', function () {
        return redirect()->route(RouteRole::dashboardRouteForUser(auth()->user()));
    })->name('dashboard');

    Route::get('/security', Security::class)->name('security');

    Route::get('/smoke-test', SmokeTest::class)->name('smoke-test');

    Route::middleware('role:admin,super_admin,director')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/leave-reasons', LeaveReasons::class)->name('leave-reasons');
    });

    // Preview any status page (200-504) so admins can check the wording and layout
    Route::middleware('role:admin,super_admin')->get('/status/{code}', function (int $code) {
        abort_unless($code >= 200 && $code <= 599, 404);

        return HttpStatus::response($code);
    })->whereNumber('code')->name('status-preview');

    Route::middleware('role:manager,director,admin,super_admin')->prefix('manager')->name('manager.')->group(function () {
        Route::get('/half-day-notices', HalfDayNotices::class)->name('half-day-notices');
    });

    // Delegation: the nav (config/portal-nav.php) and the API both include managers,
    // so the page must too. Kept under the director URL so existing links keep working.
    Route::middleware('role:manager,director,operational_manager,admin,super_admin')
        ->get('/director/delegation', Delegations::class)
        ->name('director.delegation');

    // employee
    Route::middleware('role:employee,recruiter,manager,director,operational_manager,admin,super_admin')
        ->prefix('employee')->name('employee.')->group(function () {
            Route::get('/dashboard', EmployeeDashboard::class)->name('dashboard');
            Route::get('/timesheet', Timesheet::class)->name('timesheet');
            Route::get('/timesheet-history', TimesheetHistory::class)->name('timesheet-history');
            Route::get('/projects', Projects::class)->name('projects');
            Route::post('leave/{leaveRequestId}/proof', [\App\Http\Controllers\API\LeaveAttachmentController::class, 'uploadFromPortal'])
                ->whereNumber('leaveRequestId')->name('leave.proof');
            Route::get('/leave', Leave::class)->name('leave');
            Route::get('/assets', Assets::class)->name('assets');
            Route::get('/documents', Documents::class)->name('documents');
            Route::get('/profile', Profile::class)->name('profile');
            Route::get('/security', Security::class)->name('security')->withoutMiddleware(EnsureTwoFactorEnrolled::class);
            Route::get('/notifications', Notifications::class)->name('notifications');
        });

    // manager
    Route::middleware('role:manager,director,operational_manager,admin,super_admin')
        ->prefix('manager')->name('manager.')->group(function () {
            Route::get('/dashboard', ManagerDashboard::class)->name('dashboard');
            Route::get('/pending-l1', PendingL1::class)->name('pending-l1');
            Route::get('/team-timesheets', TeamTimesheets::class)->name('team-timesheets');
            Route::get('/pending-leave', PendingLeave::class)->name('pending-leave');
            Route::get('/team-calendar', TeamCalendar::class)->name('team-calendar');
            Route::get('/team-assets', TeamAssets::class)->name('team-assets');
            Route::get('/meetings', Meetings::class)->name('meetings');
            Route::get('/team-reports', TeamReports::class)->name('team-reports');
            Route::get('/projects', ManagerProjects::class)->name('projects');
            Route::get('/overtime-approvals', OvertimeApprovals::class)->name('overtime-approvals');
        });

    // director and operational manager share the same portal surface
    Route::middleware('role:director,operational_manager,admin,super_admin')
        ->prefix('director')->name('director.')->group(function () {
            Route::get('/dashboard', DirectorDashboard::class)->name('dashboard');
            Route::get('/pending-l2', PendingL2::class)->name('pending-l2');
            Route::get('/audit-log', AuditLog::class)->name('audit-log');
            Route::get('/payroll-export', PayrollExport::class)->name('payroll-export');
            Route::get('/company-reports', CompanyReports::class)->name('company-reports');
            Route::get('/override-approvals', OverrideApprovals::class)->name('override-approvals');
            Route::get('/leave-config', LeaveConfigPage::class)->name('leave-config');
            Route::get('/timesheet-config', TimesheetConfigPage::class)->name('timesheet-config');
        });

    // admin
    Route::middleware('role:admin,super_admin')
        ->prefix('admin')->name('admin.')->group(function () {
            Route::get('/dashboard', AdminDashboard::class)->name('dashboard');
            Route::get('/employees', EmployeeManagement::class)->name('employees');
            Route::get('/employee-types', EmployeeTypes::class)->name('employee-types');
            Route::get('/roles', Roles::class)->name('roles');
            Route::get('/clients', Clients::class)->name('clients');
            Route::get('/client-templates', ClientTemplates::class)->name('client-templates');
            Route::get('/timesheet-designer/{clientId}/preview', [TimesheetDesignerController::class, 'preview'])
                ->whereNumber('clientId')->middleware('throttle:20,1')->name('designer.preview');
            Route::post('/timesheet-designer/{clientId}/publish', [TimesheetDesignerController::class, 'publish'])
                ->whereNumber('clientId')->middleware('throttle:5,1')->name('designer.publish');
            Route::get('/timesheet-designer/{clientId?}', [TimesheetDesignerController::class, 'show'])
                ->whereNumber('clientId')->name('designer');
            Route::post('/timesheet-designer/{clientId}', [TimesheetDesignerController::class, 'save'])
                ->whereNumber('clientId')->name('designer.save');
            Route::get('/assets', AssetManagement::class)->name('assets');
            Route::get('/contracts', ContractManagement::class)->name('contracts');
            Route::get('/system-config', SystemConfig::class)->name('system-config');
            Route::get('/queue-monitor', QueueMonitor::class)->name('queue-monitor');
            Route::get('/backup-restore', BackupRestore::class)->name('backup-restore');
            Route::get('/support-console', SupportConsole::class)->name('support-console');
            Route::get('/import-employees', ImportEmployees::class)->name('import-employees');
        });

    Route::middleware('role:admin,super_admin,director,operational_manager')->prefix('admin')->name('admin.')
        ->get('/projects', AdminProjects::class)->name('projects');

    // recruiter
    Route::middleware('role:recruiter,manager,director,operational_manager,admin,super_admin')
        ->prefix('recruiter')->name('recruiter.')->group(function () {
            Route::get('/dashboard', RecruiterDashboard::class)->name('dashboard');
            Route::get('/requisitions', Requisitions::class)->name('requisitions');
            Route::get('/candidates', Candidates::class)->name('candidates');
            Route::get('/pipeline', Pipeline::class)->name('pipeline');
            Route::get('/interviews', Interviews::class)->name('interviews');
            Route::get('/offers', Offers::class)->name('offers');
            Route::get('/convert', ConvertToEmployee::class)->name('convert');
            Route::get('/reports', Reports::class)->name('reports');
        });

    Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
});
