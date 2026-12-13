<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Services\TimesheetLeaveService;
use App\Services\WorkingDayService;
use App\Support\Access;
use Carbon\Carbon;

trait SelectOvertimeDates
{
    public array $overtimeDates = [];

    public function addOvertimeDate(): void
    {
        if (count($this->overtimeDates) < 31) {
            $this->overtimeDates[] = ['date' => '', 'hours' => ''];
        }
    }

    public function removeOvertimeDate(int $index): void
    {
        unset($this->overtimeDates[$index]);
        $this->overtimeDates = array_values($this->overtimeDates);
    }

    protected function setOvertimeDates(array $dates = []): void
    {
        $this->overtimeDates = [];

        foreach ($dates as $date => $hours) {
            $this->overtimeDates[] = ['date' => $date, 'hours' => $hours];
        }
    }

    public function overtimeDateOptions(string $month, int $userId): array
    {
        $actor = auth()->user();
        if (! $actor || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)
            || ((int) $actor->id !== $userId && ! Access::canManageEmployee($actor, $userId, 'timesheet'))) {
            return [];
        }

        $employee = (int) $actor->id === $userId ? $actor : User::find($userId);
        if (! $employee) {
            return [];
        }

        $date = Carbon::createFromFormat('!Y-m', $month);
        $leave = app(TimesheetLeaveService::class)->leaveDaysForMonth($employee, $date);
        $calendar = app(WorkingDayService::class);
        $options = [];

        for ($day = 1; $day <= $date->daysInMonth; $day++) {
            $value = $date->copy()->day($day);
            $key = $value->toDateString();
            $blocked = $leave->has($key);
            $description = $blocked ? 'Leave recorded' : $calendar->holidayName($value);
            $description ??= $value->isWeekend() ? 'Weekend' : 'Weekday overtime';
            $options[$key] = [
                'label' => $value->format('D, d M') . ' · ' . $description,
                'blocked' => $blocked,
            ];
        }

        return $options;
    }
}
