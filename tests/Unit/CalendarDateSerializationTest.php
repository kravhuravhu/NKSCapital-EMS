<?php

namespace Tests\Unit;

use App\Models\ApprovalDelegation;
use App\Models\AssetCustodyHistory;
use App\Models\HalfDayNotice;
use App\Models\LeaveCalendar;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalendarDateSerializationTest extends TestCase
{
    #[DataProvider('calendarDateFields')]
    public function test_calendar_date_does_not_shift_when_serialized(string $modelClass, string $field): void
    {
        $previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Africa/Johannesburg');

        try {
            $model = new $modelClass;
            $model->setDateFormat('Y-m-d H:i:s');
            $model->setAppends([]);
            $model->setRawAttributes([$field => '2026-12-17']);

            $this->assertSame('2026-12-17', $model->getAttribute($field)->toDateString());
            $this->assertSame('2026-12-17', $model->toArray()[$field]);

            $model->setRawAttributes([$field => null]);
            $this->assertNull($model->toArray()[$field]);
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    public static function calendarDateFields(): array
    {
        return [
            [LeaveRequest::class, 'start_date'],
            [LeaveRequest::class, 'end_date'],
            [LeaveCalendar::class, 'leave_date'],
            [HalfDayNotice::class, 'notice_date'],
            [ApprovalDelegation::class, 'start_date'],
            [ApprovalDelegation::class, 'end_date'],
            [Project::class, 'start_date'],
            [Project::class, 'end_date'],
            [User::class, 'hire_date'],
            [AssetCustodyHistory::class, 'checkout_date'],
            [AssetCustodyHistory::class, 'expected_return_date'],
            [AssetCustodyHistory::class, 'actual_return_date'],
        ];
    }
}
