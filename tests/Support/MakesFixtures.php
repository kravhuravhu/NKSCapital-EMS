<?php

namespace Tests\Support;

use App\Models\LeaveCalendar;
use App\Models\LeaveRequest;
use App\Models\PRTimesheet;
use App\Models\User;
use Carbon\Carbon;

/**
 * Minimal rows for the NKS schema. Only columns that have no default are set.
 */
trait MakesFixtures
{
    protected function makeUser(string $role = 'employee', array $attrs = []): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate(array_merge([
            'email' => "user{$n}@example.test",
            'password' => bcrypt('password'),
            'first_name' => 'First' . $n,
            'last_name' => 'Last' . $n,
            'role' => $role,
            'employee_number' => 'T' . str_pad((string) $n, 5, '0', STR_PAD_LEFT),
            'is_active' => true,
        ], $attrs));
    }

    /** One approved leave day on the calendar, backed by a request so the FK holds. */
    protected function makeLeaveDay(User $user, string $date, string $type = 'annual', array $flags = []): LeaveCalendar
    {
        $request = LeaveRequest::forceCreate([
            'user_id' => $user->id,
            'leave_type' => $type,
            'start_date' => $date,
            'end_date' => $date,
            'days_taken' => 1,
            'status' => 'approved',
        ]);

        return LeaveCalendar::forceCreate(array_merge([
            'user_id' => $user->id,
            'leave_date' => $date,
            'leave_type' => $type,
            'leave_request_id' => $request->id,
            'is_approved' => true,
            'is_pending_proof' => false,
            'is_unpaid_conversion' => false,
        ], $flags));
    }

    protected function makeTimesheet(User $user, string $month, string $status = 'draft'): PRTimesheet
    {
        return PRTimesheet::forceCreate([
            'user_id' => $user->id,
            'month_year' => Carbon::parse($month)->startOfMonth()->format('Y-m-d'),
            'status' => $status,
        ]);
    }

    protected function addWorkRow(PRTimesheet $timesheet, string $date, float $hours, bool $overtime = false): void
    {
        $timesheet->details()->create([
            'entry_type' => 'work',
            'work_date' => $date,
            'project_id' => null,
            'hours_worked' => $hours,
            'is_overtime' => $overtime,
            'is_billable' => true,
            'task_description' => 'Test work',
        ]);
    }
}