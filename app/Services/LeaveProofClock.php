<?php

namespace App\Services;

use Carbon\Carbon;

/** Schedule in SAST, persist instants in the application's timezone. */
final class LeaveProofClock
{
    public const ZONE = 'Africa/Johannesburg';

    public function __construct(private WorkingDayService $calendar) {}

    public function returnAt(Carbon $end): Carbon
    {
        // Leave dates are calendar dates, never shift them across midnight.
        $lastDay = Carbon::parse($end->toDateString(), self::ZONE);

        return $this->calendar->addWorkingDays($lastDay, 1)->setTime(8, 0);
    }

    public function deadline(Carbon $end, ?Carbon $approvedAt = null): Carbon
    {
        $first = $this->returnAt($end);
        $approval = ($approvedAt ?? now())->copy()->timezone(self::ZONE);
        if ($approval->gt($first)) {
            // A late manager decision cannot consume an employee's upload window.
            $first = $this->calendar->addWorkingDays($approval, 1);
        }

        return $this->calendar->addWorkingDays($first, 2)->setTime(13, 0)
            ->timezone(config('app.timezone'));
    }

    /** At most one delivery per slot. Never replay a backlog of old messages. */
    public function slot(Carbon $now): ?Carbon
    {
        $time = $now->copy()->timezone(self::ZONE);
        if ($time->hour < 8 || $time->hour >= 17 || !$this->calendar->isWorkingDay($time)) {
            return null;
        }

        return $time->setTime(intdiv($time->hour, 4) * 4, 0)->timezone(config('app.timezone'));
    }
}
