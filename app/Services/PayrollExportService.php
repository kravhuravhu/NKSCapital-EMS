<?php

namespace App\Services;

use App\Models\LeaveCalendar;
use App\Models\PRTimesheet;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use App\Models\SystemConfig;

class PayrollExportService
{
    /**
     * Generate payroll export data for approved timesheets
     */
    public function generatePayrollData(?string $monthYear = null, ?int $userId = null, bool $includeExported = false): array
    {
        $monthYear = $this->normalizeMonth($monthYear);
        $otMultiplier = (float) SystemConfig::get('payroll.overtime_multiplier', 1.5);
        $weekendMultiplier = (float) SystemConfig::get('payroll.weekend_holiday_multiplier', $otMultiplier);

        $query = PRTimesheet::with([
            'user:id,employee_number,first_name,last_name,email,department,position,service_type',
            'user.contracts' => fn ($q) => $q->where('status', 'active')->latest('effective_date'),
            'level1Approver:id,first_name,last_name',
            'level2Approver:id,first_name,last_name',
            'details',
        ])->where('status', 'approved');

        if (!$includeExported) {
            $query->where('exported_to_payroll', false);
        }
        if ($monthYear) {
            $query->where('month_year', $monthYear);
        }
        if ($userId) {
            $query->where('user_id', $userId);
        }

        $timesheets = $query->get();
        $payrollData = [];
        $totalAmount = 0;

        foreach ($timesheets as $timesheet) {
            $hourlyRate = $this->getHourlyRate($timesheet->user);
            $work = $timesheet->details->where('entry_type', 'work');

            // Legacy rows carry no hour_category; fall back to is_overtime so old data stays priced.
            $regularHours = (float) $work
                ->filter(fn ($d) => ($d->hour_category ?? ($d->is_overtime ? 'overtime' : 'standard')) === 'standard')
                ->sum('hours_worked');
            $overtimeHours = (float) $work
                ->filter(fn ($d) => ($d->hour_category ?? ($d->is_overtime ? 'overtime' : 'standard')) === 'overtime')
                ->sum('hours_worked');
            $weekendHolidayHours = (float) $work->where('hour_category', 'weekend_holiday')->sum('hours_worked');

            $leaveRows = $timesheet->details->where('entry_type', 'leave');
            $leaveDays = $leaveRows->count();
            $halfLeaveDays = $this->halfLeaveDays($timesheet);
            $unpaidLeaveDays = $this->unpaidLeaveDays($timesheet);
            $paidLeaveDays = max(0.0, ($leaveDays - ($halfLeaveDays * 0.5)) - $unpaidLeaveDays);
            $holidayDays = $timesheet->details->where('entry_type', 'holiday')->count();

            // Permanent/salaried employees do not lose pay for paid leave or statutory holidays
            $isSalaried = $timesheet->user->service_type === 'permanent';
            $payableRegularHours = $regularHours + ($isSalaried ? (($paidLeaveDays + $holidayDays) * 8.0) : 0.0);

            $regularAmount = $payableRegularHours * $hourlyRate;
            $overtimeAmount = $overtimeHours * ($hourlyRate * $otMultiplier);
            $weekendAmount = $weekendHolidayHours * ($hourlyRate * $weekendMultiplier);
            $lineTotal = $regularAmount + $overtimeAmount + $weekendAmount;
            $totalAmount += $lineTotal;

            $payrollData[] = [
                'employee_number' => $timesheet->user->employee_number,
                'employee_name' => $timesheet->user->full_name,
                'department' => $timesheet->user->department,
                'position' => $timesheet->user->position,
                'month' => $timesheet->month_year->format('F Y'),
                'timesheet_id' => $timesheet->id,
                'regular_hours' => $regularHours,
                'payable_regular_hours' => $payableRegularHours,
                'overtime_hours' => $overtimeHours,
                'weekend_holiday_hours' => $weekendHolidayHours,
                'leave_days' => $leaveDays,
                'paid_leave_days' => $paidLeaveDays,
                'unpaid_leave_days' => $unpaidLeaveDays,
                'holiday_days' => $holidayDays,
                'hourly_rate' => $hourlyRate,
                'regular_amount' => round($regularAmount, 2),
                'overtime_amount' => round($overtimeAmount, 2),
                'weekend_holiday_amount' => round($weekendAmount, 2),
                'total_amount' => round($lineTotal, 2),
                'l1_approver' => $timesheet->level1Approver?->full_name,
                'l2_approver' => $timesheet->level2Approver?->full_name,
                'approved_date' => $timesheet->level2_approved_at?->format('Y-m-d H:i'),
                'pdf_hash' => $timesheet->pdf_hash,
            ];
        }

        return [
            'timesheets' => $payrollData,
            'summary' => [
                'total_employees' => count($payrollData),
                'total_regular_hours' => array_sum(array_column($payrollData, 'regular_hours')),
                'total_overtime_hours' => array_sum(array_column($payrollData, 'overtime_hours')),
                'total_weekend_holiday_hours' => array_sum(array_column($payrollData, 'weekend_holiday_hours')),
                'total_leave_days' => array_sum(array_column($payrollData, 'leave_days')),
                'total_unpaid_leave_days' => array_sum(array_column($payrollData, 'unpaid_leave_days')),
                'timesheet_ids' => array_column($payrollData, 'timesheet_id'),
                'total_amount' => round($totalAmount, 2),
                'generated_at' => now()->format('Y-m-d H:i:s'),
                'generated_by' => auth()->user()?->full_name ?? 'System',
            ],
        ];
    }

    private function halfLeaveDays(PRTimesheet $timesheet): int
    {
        $month = Carbon::parse($timesheet->month_year);
        return LeaveCalendar::where('user_id', $timesheet->user_id)
            ->whereBetween('leave_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->where('is_half_day', true)
            ->count();
    }

    /**
     * Get hourly rate for a user
     */
    private function getHourlyRate(User $user): float
    {
        $contract = $user->contracts()->where('status', 'active')->latest('effective_date')->first();
        if ($contract && $contract->salary_annual) {
            return round((float) $contract->salary_annual / 2080, 2);
        }
        return (float) SystemConfig::get('payroll.default_hourly_rate', 500.00);
    }

    private function normalizeMonth(?string $monthYear): ?string
    {
        if ($monthYear === null || $monthYear === '') {
            return null;
        }

        return Carbon::parse(strlen($monthYear) === 7 ? $monthYear . '-01' : $monthYear)->startOfMonth()->format('Y-m-d');
    }

    /** Days the employee was away without pay: unpaid leave and leave converted to unpaid. */
    private function unpaidLeaveDays(PRTimesheet $timesheet): int
    {
        $month = Carbon::parse($timesheet->month_year);

        return LeaveCalendar::where('user_id', $timesheet->user_id)
            ->whereBetween('leave_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->where(fn ($q) => $q->where('leave_type', 'unpaid')->orWhere('is_unpaid_conversion', true))
            ->count();
    }

    /**
     * Mark exactly the timesheets that were exported. Never "everything approved this month":
     * a timesheet approved after the export was generated must stay available for the next run.
     */
    public function markAsExported(array $timesheetIds): int
    {
        if (empty($timesheetIds)) {
            return 0;
        }

        return PRTimesheet::whereIn('id', $timesheetIds)
            ->where('status', 'approved')
            ->where('exported_to_payroll', false)
            ->update([
                'exported_to_payroll' => true,
                'exported_at' => now(),
            ]);
    }

    /**
     * Export payroll data to CSV
     */
    public function exportToCsv(array $payrollData, ?string $filename = null): string
    {
        $filename = $filename ?? 'payroll-export-' . now()->format('Y-m-d-H-i-s') . '.csv';
        $path = 'payroll-exports/' . $filename;

        $handle = fopen('php://temp', 'r+');

        // Headers
        fputcsv($handle, [
            'Employee Number',
            'Employee Name',
            'Department',
            'Position',
            'Month',
            'Regular Hours',
            'Overtime Hours',
            'Weekend / Holiday Hours',
            'Leave Days',
            'Unpaid Leave Days',
            'Hourly Rate (R)',
            'Regular Amount (R)',
            'Overtime Amount (R)',
            'Weekend / Holiday Amount (R)',
            'Total Amount (R)',
            'L1 Approver',
            'L2 Approver',
            'Approved Date',
            'PDF Hash',
        ]);

        // Data
        foreach ($payrollData['timesheets'] as $row) {
            fputcsv($handle, [
                $row['employee_number'],
                $row['employee_name'],
                $row['department'],
                $row['position'],
                $row['month'],
                $row['regular_hours'],
                $row['overtime_hours'],
                $row['weekend_holiday_hours'],
                $row['leave_days'],
                $row['unpaid_leave_days'],
                $row['hourly_rate'],
                $row['regular_amount'],
                $row['overtime_amount'],
                $row['weekend_holiday_amount'],
                $row['total_amount'],
                $row['l1_approver'],
                $row['l2_approver'],
                $row['approved_date'],
                $row['pdf_hash'],
            ]);
        }

        // Summary rows
        fputcsv($handle, []);
        fputcsv($handle, ['SUMMARY']);
        fputcsv($handle, [
            'Total Employees',
            $payrollData['summary']['total_employees'],
        ]);
        fputcsv($handle, [
            'Total Regular Hours',
            $payrollData['summary']['total_regular_hours'],
        ]);
        fputcsv($handle, [
            'Total Overtime Hours',
            $payrollData['summary']['total_overtime_hours'],
        ]);
        fputcsv($handle, [
            'Total Weekend / Holiday Hours',
            $payrollData['summary']['total_weekend_holiday_hours'],
        ]);
        fputcsv($handle, [
            'Total Leave Days',
            $payrollData['summary']['total_leave_days'],
        ]);
        fputcsv($handle, [
            'Total Unpaid Leave Days',
            $payrollData['summary']['total_unpaid_leave_days'],
        ]);
        fputcsv($handle, [
            'Total Amount (R)',
            $payrollData['summary']['total_amount'],
        ]);

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        Storage::disk('public')->put($path, $content);

        return $path;
    }
}