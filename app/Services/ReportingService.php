<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\Contract;
use App\Models\Interview;
use App\Models\LeaveRequest;
use App\Models\Offer;
use App\Models\PRTimesheet;
use App\Models\PSTimesheet;
use App\Models\Requisition;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\SystemConfig;

class ReportingService
{
    // ============================================================
    // EMPLOYEE TIMESHEET REPORT
    // ============================================================
    public function employeeTimesheetReport(User $user, Carbon $from, Carbon $to): array
    {
        if ($user->isPS()) {
            $timesheets = PSTimesheet::with('details.project')
                ->where('user_id', $user->id)
                ->whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])
                ->get();

            return [
                'type' => 'ps',
                'employee' => $user->only(['id', 'first_name', 'last_name', 'employee_number', 'position']),
                'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
                'summary' => [
                    'total_timesheets' => $timesheets->count(),
                    'total_hours' => $timesheets->sum(fn ($t) => $t->total_hours),
                    'completed' => $timesheets->where('status', 'submitted_to_client')->count(),
                    'in_progress' => $timesheets->whereIn('status', ['draft', 'template_generated', 'external_pending', 'external_signed'])->count(),
                ],
                'records' => $timesheets->map(fn ($t) => [
                    'id' => $t->id,
                    'month' => $t->month_year->format('Y-m'),
                    'status' => $t->status,
                    'total_hours' => $t->total_hours,
                    'client_emailed_at' => $t->client_emailed_at,
                ]),
            ];
        }

        // PR
        $timesheets = PRTimesheet::with('details.project')
            ->where('user_id', $user->id)
            ->whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->get();

        return [
            'type' => 'pr',
            'employee' => $user->only(['id', 'first_name', 'last_name', 'employee_number', 'position']),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'total_timesheets' => $timesheets->count(),
                'total_regular_hours' => $timesheets->sum('total_regular_hours'),
                'total_overtime_hours' => $timesheets->sum('total_overtime_hours'),
                'total_weekend_holiday_hours' => $timesheets->sum('total_weekend_holiday_hours'),
                'approved' => $timesheets->where('status', 'approved')->count(),
                'rejected' => $timesheets->where('status', 'rejected')->count(),
                'pending' => $timesheets->whereIn('status', ['pending_l1', 'pending_l2'])->count(),
            ],
            'records' => $timesheets->map(fn ($t) => [
                'id' => $t->id,
                'month' => $t->month_year->format('Y-m'),
                'status' => $t->status,
                'regular_hours' => $t->total_regular_hours,
                'overtime_hours' => $t->total_overtime_hours,
                'weekend_holiday_hours' => $t->total_weekend_holiday_hours,
                'approved_at' => $t->approvedAt(),
            ]),
        ];
    }

    // ============================================================
    // MANAGER — TEAM PERFORMANCE
    // ============================================================
    public function teamPerformanceReport(User $manager, Carbon $from, Carbon $to): array
    {
        $team = User::where('manager_id', $manager->id)
            ->get(['id', 'first_name', 'last_name', 'employee_number', 'position']);
        $teamIds = $team->modelKeys();
        $period = [$from->toDateString(), $to->toDateString()];

        $timesheets = PRTimesheet::whereIn('user_id', $teamIds)
            ->whereBetween('month_year', $period)
            ->get();

        $leaves = LeaveRequest::whereIn('user_id', $teamIds)
            ->whereBetween('start_date', $period)
            ->get();

        $timesheetsByEmployee = $timesheets->groupBy('user_id');
        $leaveByEmployee = $leaves->groupBy('user_id');

        $byEmployee = $team->toBase()
            ->filter(fn (User $employee) => $timesheetsByEmployee->has($employee->id) || $leaveByEmployee->has($employee->id))
            ->map(function (User $employee) use ($timesheetsByEmployee, $leaveByEmployee) {
                $group = $timesheetsByEmployee->get($employee->id, collect());
                $requests = $leaveByEmployee->get($employee->id, collect());
                $count = $group->count();
                $approved = $group->where('status', 'approved')->count();

                return [
                    'employee' => $employee->only(['id', 'first_name', 'last_name', 'employee_number', 'position']),
                    'timesheets_submitted' => $count,
                    'approved' => $approved,
                    'rejected' => $group->where('status', 'rejected')->count(),
                    'pending' => $group->whereIn('status', ['pending_l1', 'pending_l2', 'draft'])->count(),
                    'total_regular_hours' => round($group->sum('total_regular_hours'), 2),
                    'total_overtime_hours' => round($group->sum('total_overtime_hours'), 2),
                    'total_weekend_holiday_hours' => round($group->sum('total_weekend_holiday_hours'), 2),
                    'approval_rate' => $count > 0 ? round($approved / $count * 100, 2) : 0,
                    'leave_requests' => $requests->count(),
                    'leave_days' => round($requests->sum('days_taken'), 2),
                ];
            })->values();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'manager' => $manager->only(['id', 'first_name', 'last_name']),
            'team_size' => $team->count(),
            'summary' => [
                'total_timesheets' => $timesheets->count(),
                'total_approved' => $timesheets->where('status', 'approved')->count(),
                'total_rejected' => $timesheets->where('status', 'rejected')->count(),
                'total_regular_hours' => round($timesheets->sum('total_regular_hours'), 2),
                'total_overtime_hours' => round($timesheets->sum('total_overtime_hours'), 2),
                'total_weekend_holiday_hours' => round($timesheets->sum('total_weekend_holiday_hours'), 2),
                'total_leave_requests' => $leaves->count(),
                'total_leave_days' => round($leaves->sum('days_taken'), 2),
            ],
            'by_employee' => $byEmployee,
            'leave_breakdown' => [
                'annual' => round($leaves->where('leave_type', 'annual')->sum('days_taken'), 2),
                'sick' => round($leaves->where('leave_type', 'sick')->sum('days_taken'), 2),
                'family' => round($leaves->where('leave_type', 'family')->sum('days_taken'), 2),
                'unpaid' => round($leaves->where('leave_type', 'unpaid')->sum('days_taken'), 2),
                'study' => round($leaves->where('leave_type', 'study')->sum('days_taken'), 2),
                'maternity' => round($leaves->where('leave_type', 'maternity')->sum('days_taken'), 2),
                'paternity' => round($leaves->where('leave_type', 'paternity')->sum('days_taken'), 2),
            ],
        ];
    }

    // ============================================================
    // DIRECTOR — COMPANY KPI
    // ============================================================
    public function companyKpiReport(Carbon $from, Carbon $to): array
    {
        $users = User::where('is_active', true)->get();
        $psUsers = $users->where('employee_type', 'ps');
        $prUsers = $users->where('employee_type', 'pr');

        $prTimesheets = PRTimesheet::whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get();
        $psTimesheets = PSTimesheet::whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get();

        $leaves = LeaveRequest::whereBetween('start_date', [$from, $to])->get();

        $contracts = Contract::with('user:id,first_name,last_name,position')
            ->whereBetween('effective_date', [$from, $to])->get();

        // Monthly trend (last 6 months)
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $trend[] = [
                'month' => $m->format('M Y'),
                'pr_timesheets' => PRTimesheet::whereYear('month_year', $m->year)
                    ->whereMonth('month_year', $m->month)->count(),
                'ps_timesheets' => PSTimesheet::whereYear('month_year', $m->year)
                    ->whereMonth('month_year', $m->month)->count(),
                'leave_requests' => LeaveRequest::whereYear('start_date', $m->year)
                    ->whereMonth('start_date', $m->month)->count(),
            ];
        }

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'workforce' => [
                'total_employees' => $users->count(),
                'ps_employees' => $psUsers->count(),
                'pr_employees' => $prUsers->count(),
                'by_department' => $users->groupBy('department')->map->count(),
                'by_service_type' => $users->groupBy('service_type')->map->count(),
            ],
            'timesheets' => [
                'pr_total' => $prTimesheets->count(),
                'pr_approved' => $prTimesheets->where('status', 'approved')->count(),
                'pr_pending' => $prTimesheets->whereIn('status', ['pending_l1', 'pending_l2'])->count(),
                'ps_total' => $psTimesheets->count(),
                'ps_completed' => $psTimesheets->where('status', 'submitted_to_client')->count(),
                'total_regular_hours' => round($prTimesheets->sum('total_regular_hours'), 2),
                'total_overtime_hours' => round($prTimesheets->sum('total_overtime_hours'), 2),
                'total_weekend_holiday_hours' => round($prTimesheets->sum('total_weekend_holiday_hours'), 2),
            ],
            'leave' => [
                'total_requests' => $leaves->count(),
                'approved' => $leaves->whereIn('status', ['approved', 'auto_approved'])->count(),
                'rejected' => $leaves->where('status', 'rejected')->count(),
                'total_days' => round($leaves->sum('days_taken'), 2),
                'by_type' => [
                    'annual' => round($leaves->where('leave_type', 'annual')->sum('days_taken'), 2),
                    'sick' => round($leaves->where('leave_type', 'sick')->sum('days_taken'), 2),
                    'family' => round($leaves->where('leave_type', 'family')->sum('days_taken'), 2),
                    'unpaid' => round($leaves->where('leave_type', 'unpaid')->sum('days_taken'), 2),
                ],
            ],
            'contracts' => [
                'active' => Contract::where('status', 'active')->count(),
                'expiring_30' => Contract::expiringSoon(30)->count(),
                'expiring_60' => Contract::expiringSoon(60)->count(),
                'new_in_period' => $contracts->count(),
            ],
            'assets' => [
                'total' => Asset::count(),
                'loaned' => Asset::where('status', 'loaned')->count(),
                'overdue' => Asset::overdue()->count(),
                'in_repair' => Asset::whereIn('status', ['repair_requested', 'maintenance'])->count(),
            ],
            'recruitment' => [
                'open_requisitions' => Requisition::where('status', 'open')->count(),
                'active_candidates' => Candidate::whereNotIn('current_stage', ['hired', 'rejected', 'withdrawn'])->count(),
                'hired_in_period' => Candidate::where('current_stage', 'hired')
                    ->whereBetween('hire_date', [$from, $to])->count(),
                'active_offers' => Offer::where('status', 'extended')->count(),
            ],
            'monthly_trend' => $trend,
        ];
    }

    // ============================================================
    // DIRECTOR — FINANCIAL
    // ============================================================
    public function financialReport(Carbon $from, Carbon $to): array
    {
        $prTimesheets = PRTimesheet::where('status', 'approved')
            ->whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with('user:id,first_name,last_name,employee_number,position')
            ->get();

        $psTimesheets = PSTimesheet::where('status', 'submitted_to_client')
            ->whereBetween('month_year', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with('user:id,first_name,last_name,employee_number')
            ->get();

        // Financial configuration
        $defaultRate = (float) SystemConfig::get('payroll.default_hourly_rate', 500.00);
        $overtimeMultiplier = (float) SystemConfig::get('payroll.overtime_multiplier', 1.5);
        $psMultiplier = (float) SystemConfig::get('payroll.ps_billing_multiplier', 1.6);

        // Get hourly rate from employee's active contract
        $rateFor = function ($user) use ($defaultRate) {
            $contract = $user?->contracts()
                ->where('status', 'active')
                ->latest('effective_date')
                ->first();

            return ($contract && $contract->salary_annual)
                ? round((float) $contract->salary_annual / 2080, 2)
                : $defaultRate;
        };

        // Calculate PR employee costs
        $prCost = $prTimesheets->sum(function ($t) use ($rateFor, $overtimeMultiplier) {
            $rate = $rateFor($t->user);

            return ($t->total_regular_hours * $rate)
                + ($t->total_overtime_hours * $rate * $overtimeMultiplier);
        });

        // Calculate PS client billing
        $psBilling = $psTimesheets->sum(function ($t) use ($rateFor, $psMultiplier) {
            return $t->total_hours * ($rateFor($t->user) * $psMultiplier);
        });

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],

            'summary' => [
                'pr_timesheets_approved' => $prTimesheets->count(),
                'pr_cost_estimate' => round($prCost, 2),
                'ps_timesheets_billed' => $psTimesheets->count(),
                'ps_billing_estimate' => round($psBilling, 2),
                'gross_margin' => round($psBilling - $prCost, 2),
            ],

            'default_hourly_rate' => $defaultRate,

            // PR employee breakdown
            'by_employee' => $prTimesheets->groupBy('user_id')
                ->map(function ($group) use ($rateFor, $overtimeMultiplier) {
                    $user = $group->first()->user;

                    $reg = $group->sum('total_regular_hours');
                    $ot = $group->sum('total_overtime_hours');

                    $rate = $rateFor($user);

                    return [
                        'employee' => $user->only([
                            'id',
                            'first_name',
                            'last_name',
                            'employee_number',
                            'position',
                        ]),
                        'regular_hours' => round($reg, 2),
                        'overtime_hours' => round($ot, 2),
                        'weekend_holiday_hours' => round($group->sum('total_weekend_holiday_hours'), 2),
                        'hourly_rate' => $rate,
                        'estimated_cost' => round(
                            ($reg * $rate) + ($ot * $rate * $overtimeMultiplier),
                            2
                        ),
                    ];
                })->values(),

            // PS client breakdown
            'ps_by_client' => $psTimesheets
                ->groupBy(fn ($t) => $t->user->client?->company_name ?? 'Unassigned')
                ->map(function ($group, $client) use ($rateFor, $psMultiplier) {

                    $totalBilling = $group->sum(function ($t) use ($rateFor, $psMultiplier) {
                        return $t->total_hours * ($rateFor($t->user) * $psMultiplier);
                    });

                    return [
                        'client' => $client,
                        'total_hours' => round($group->sum('total_hours'), 2),
                        'estimated_billing' => round($totalBilling, 2),
                    ];
                })->values(),
        ];
    }

    // ============================================================
    // ADMIN — SYSTEM USAGE
    // ============================================================
    public function systemUsageReport(Carbon $from, Carbon $to): array
    {
        $base = AuditLog::whereBetween('timestamp', [$from, $to]);

        $totalRequests = (clone $base)->count();
        $successRequests = (clone $base)->where('log_type', 'success')->count();
        $errorRequests = (clone $base)->where('log_type', 'error')->count();
        $warningRequests = (clone $base)->where('log_type', 'warning')->count();
        $slowRequests = (clone $base)->where('is_slow', true)->count();

        $avgDuration = (clone $base)->whereNotNull('duration_ms')->avg('duration_ms');

        $topEndpoints = (clone $base)->selectRaw('request_path, COUNT(*) as count')
            ->whereNotNull('request_path')
            ->groupBy('request_path')
            ->orderByDesc('count')
            ->limit(20)
            ->get();

        $topUsers = (clone $base)->selectRaw('user_id, COUNT(*) as count')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->orderByDesc('count')
            ->limit(20)
            ->with('user:id,first_name,last_name,email,role')
            ->get();

        $statusBreakdown = (clone $base)->selectRaw('http_status, COUNT(*) as count')
            ->whereNotNull('http_status')
            ->groupBy('http_status')
            ->orderByDesc('count')
            ->get();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'total_requests' => $totalRequests,
                'success_requests' => $successRequests,
                'warning_requests' => $warningRequests,
                'error_requests' => $errorRequests,
                'slow_requests' => $slowRequests,
                'avg_duration_ms' => round((float) $avgDuration, 2),
                'error_rate_percent' => $totalRequests > 0 ? round(($errorRequests / $totalRequests) * 100, 2) : 0,
                'slow_rate_percent' => $totalRequests > 0 ? round(($slowRequests / $totalRequests) * 100, 2) : 0,
            ],
            'top_endpoints' => $topEndpoints,
            'top_users' => $topUsers->map(fn ($r) => [
                'user_id' => $r->user_id,
                'name' => $r->user?->full_name,
                'email' => $r->user?->email,
                'role' => $r->user?->role,
                'count' => $r->count,
            ]),
            'status_breakdown' => $statusBreakdown,
        ];
    }

    // ============================================================
    // RECRUITMENT — PIPELINE
    // ============================================================
    public function recruitmentPipelineReport(Carbon $from, Carbon $to): array
    {
        $candidates = Candidate::whereBetween('applied_date', [$from, $to])
            ->with('requisition:id,requisition_code,title,department')
            ->get();

        $requisitions = Requisition::whereBetween('created_at', [$from, $to])->get();
        $offers = Offer::whereBetween('created_at', [$from, $to])->get();
        $interviews = Interview::whereBetween('scheduled_at', [$from, $to])->get();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'requisitions' => [
                'total' => $requisitions->count(),
                'open' => $requisitions->where('status', 'open')->count(),
                'closed' => $requisitions->where('status', 'closed')->count(),
                'by_department' => $requisitions->groupBy('department')->map->count(),
            ],
            'candidates' => [
                'total' => $candidates->count(),
                'by_stage' => $candidates->groupBy('current_stage')->map->count(),
                'by_source' => $candidates->groupBy('source')->map->count(),
            ],
            'interviews' => [
                'total' => $interviews->count(),
                'completed' => $interviews->where('status', 'completed')->count(),
                'cancelled' => $interviews->where('status', 'cancelled')->count(),
                'avg_feedback_rating' => round((float) $interviews->avg('feedback_rating'), 2),
            ],
            'offers' => [
                'total' => $offers->count(),
                'accepted' => $offers->where('status', 'accepted')->count(),
                'declined' => $offers->where('status', 'declined')->count(),
                'pending' => $offers->where('status', 'extended')->count(),
                'acceptance_rate' => $offers->count() > 0
                    ? round(($offers->where('status', 'accepted')->count() / $offers->count()) * 100, 2) : 0,
                'avg_salary_offered' => round((float) $offers->avg('salary_offered'), 2),
            ],
            'funnel' => [
                'applied' => $candidates->count(),
                'screening' => $candidates->whereIn('current_stage', ['screening', 'interview', 'offer', 'hired'])->count(),
                'interview' => $candidates->whereIn('current_stage', ['interview', 'offer', 'hired'])->count(),
                'offer' => $candidates->whereIn('current_stage', ['offer', 'hired'])->count(),
                'hired' => $candidates->where('current_stage', 'hired')->count(),
            ],
        ];
    }

    // ============================================================
    // COMPLIANCE — AUDIT
    // ============================================================
    public function complianceAuditReport(Carbon $from, Carbon $to): array
    {
        $base = AuditLog::whereBetween('timestamp', [$from, $to]);

        $totals = [
            'total_events' => (clone $base)->count(),
            'critical' => (clone $base)->where('severity', 'critical')->count(),
            'errors' => (clone $base)->where('severity', 'error')->count(),
            'warnings' => (clone $base)->where('severity', 'warning')->count(),
            'success' => (clone $base)->where('severity', 'success')->count(),
        ];

        $bySeverity = (clone $base)->selectRaw('severity, COUNT(*) as count')
            ->groupBy('severity')->pluck('count', 'severity');

        $topActions = (clone $base)->selectRaw('action, COUNT(*) as count')
            ->groupBy('action')->orderByDesc('count')->limit(15)->pluck('count', 'action');

        $topTables = (clone $base)->selectRaw('table_name, COUNT(*) as count')
            ->groupBy('table_name')->orderByDesc('count')->limit(15)->pluck('count', 'table_name');

        $criticalEvents = (clone $base)->whereIn('severity', ['critical', 'error'])
            ->orderByDesc('timestamp')
            ->limit(50)
            ->get(['id', 'timestamp', 'action', 'user_id', 'table_name', 'record_id', 'http_status', 'error_message']);

        $chainStatus = AuditService::verifyChain();

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => $totals,
            'by_severity' => $bySeverity,
            'top_actions' => $topActions,
            'top_tables' => $topTables,
            'critical_events' => $criticalEvents,
            'chain_integrity' => $chainStatus,
        ];
    }
}