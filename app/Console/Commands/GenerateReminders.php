<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\PRTimesheet;
use App\Models\PSTimesheet;
use App\Models\User;
use App\Models\Notification;
use App\Services\NotificationService;
use App\Services\TimesheetRulesService;
use Illuminate\Support\Facades\Route;

class GenerateReminders extends Command
{
    protected $signature = 'reminders:generate
                            {--type=all : all|timesheet|leave|contract|asset}
                            {--urgent : Send urgent reminder}';

    protected $description = 'Generate reminder notifications across modules';

    public function handle(NotificationService $notifications): int
    {
        $type = $this->option('type');
        $urgent = $this->option('urgent');
        $month = now()->startOfMonth()->format('Y-m-d');

        $count = 0;

        if (in_array($type, ['all', 'timesheet'])) {
            $count += $this->timesheetReminders($notifications);
        }

        $this->info("Reminders generated: {$count}");

        return self::SUCCESS;
    }

    /**
     * Reminders follow the real deadline: a few days before, on the day, and after it passes.
     * Only employees who still owe a timesheet are told, each stage once per month, and
     * a manager gets one digest of who is still outstanding.
     */
    private function timesheetReminders(NotificationService $notifications): int
    {
        $rules = app(TimesheetRulesService::class);
        $today = now()->startOfDay();
        $count = 0;

        foreach ([now()->startOfMonth(), now()->subMonthNoOverflow()->startOfMonth()] as $month) {
            $stage = $rules->reminderStage($today, $month);

            if (! $stage) {
                continue;
            }

            $deadline = $rules->deadline($month);
            $days = (int) $today->diffInDays($deadline->copy()->startOfDay(), false);
            $label = $month->format('F Y');
            $due = $deadline->format('d M');
            $key = 'ts:' . $month->format('Y-m') . ':' . $stage;
            $url = Route::has('portal.employee.timesheet') ? route('portal.employee.timesheet', [], false) : '/employee/timesheet';

            [$type, $title, $message, $priority] = match (true) {
                $stage === 'upcoming' => ['TIMESHEET_REMINDER', 'Timesheet Reminder', "Your {$label} timesheet is due on {$due}. {$days} " . ($days === 1 ? 'day' : 'days') . ' left.', 'normal'],
                $stage === 'due' => ['TIMESHEET_REMINDER_URGENT', 'Timesheet Due Today', "Your {$label} timesheet is due today. Please submit it before the day ends.", 'urgent'],
                default => ['TIMESHEET_REMINDER_URGENT', 'Timesheet Overdue', "Your {$label} timesheet was due on {$due} and is " . abs($days) . ' ' . (abs($days) === 1 ? 'day' : 'days') . ' overdue. Please submit it now.', 'urgent'],
            };

            $outstanding = $rules->unsubmittedEmployees($month);

            foreach ($outstanding as $employee) {
                if (Notification::where('user_id', $employee->id)->where('group_key', $key)->exists()) {
                    continue;
                }

                $notifications->send($employee, $type, $title, $message, 'timesheet', $priority, $url, 'Open timesheet', null, null, $key);
                $count++;
            }

            if ($stage === 'late3') {
                $count += $this->managerDigest($notifications, $outstanding, $label, $key . ':mgr');
            }
        }

        return $count;
    }

    private function managerDigest(NotificationService $notifications, $outstanding, string $label, string $key): int
    {
        $sent = 0;

        foreach ($outstanding->whereNotNull('manager_id')->groupBy('manager_id') as $managerId => $people) {
            $manager = User::where('is_active', true)->find($managerId);

            if (! $manager || Notification::where('user_id', $manager->id)->where('group_key', $key)->exists()) {
                continue;
            }

            $names = $people->take(8)->map(fn ($p) => $p->full_name)->implode(', ');
            $more = $people->count() > 8 ? ' and ' . ($people->count() - 8) . ' more' : '';

            $notifications->send(
                $manager, 'TIMESHEET_OVERDUE_TEAM', 'Team Timesheets Overdue',
                "{$people->count()} of your team have not submitted their {$label} timesheet: {$names}{$more}.",
                'timesheet', 'normal', null, null, null, null, $key
            );
            $sent++;
        }

        return $sent;
    }
}