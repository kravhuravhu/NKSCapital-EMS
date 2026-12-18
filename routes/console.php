<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\LoginOtp;
use App\Services\QrLoginService;
use App\Services\LeaveAccrualService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// M6 - Leave proof reminders
Schedule::command('leave:send-proof-reminders')->everyMinute()->withoutOverlapping(10);

// Leave accrual: idempotent, so a daily run also catches up after a missed night.
// It does nothing until the first manual run: php artisan leave:accrue --from=YYYY-MM-DD
Schedule::command('leave:accrue')->dailyAt('01:30')->withoutOverlapping()->onOneServer();

// Offboarding: accounts are switched off the day after the last working day
Schedule::command('employees:apply-terminations')->dailyAt('00:20')->withoutOverlapping()->onOneServer();

// M7 - Asset overdue escalation
Schedule::command('assets:check-overdue')->dailyAt('08:00');

// M7 - Contract expiry alerts
Schedule::command('contracts:check-expiry')->dailyAt('06:00');

// M11 - Reminder generation
// Timesheet reminders follow the real deadline; the command decides which stage (if any) is due today
Schedule::command('reminders:generate --type=timesheet')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('reminders:generate --type=contract')->dailyAt('07:00');

// M13 - Health check (daily)
Schedule::command('deploy:check')->dailyAt('05:00');

Schedule::command('launch:check')->dailyAt('04:00');

Schedule::command('smoke:roles')->everySixHours();

Schedule::call(function () {
    app(LeaveAccrualService::class)->yearEnd(now()->subYear()->year, true);
})->yearlyOn(1, 1, '02:00')->name('leave-year-end')->withoutOverlapping();

// login OTP cleanup
Schedule::call(fn () => app(QrLoginService::class)->expireStale())->everyMinute();
Schedule::call(function () {
    LoginOtp::where('expires_at', '<', now()->subDay())->delete();
})->daily();