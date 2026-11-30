<?php

namespace Tests\Unit;

use App\Services\TimesheetLeaveService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class TimesheetLeaveLabelTest extends TestCase
{
    public function test_labels(): void
    {
        $this->assertSame('On leave (Annual)', TimesheetLeaveService::label('annual'));
        $this->assertSame('On leave (Sick) - proof pending', TimesheetLeaveService::label('sick', true));
        $this->assertSame('On leave (Sick) - converted to unpaid', TimesheetLeaveService::label('sick', true, true));
    }

    public function test_weekdays_in_month(): void
    {
        // November 2026: 30 days, starts on a Sunday, so 21 weekdays
        $this->assertSame(21, (new TimesheetLeaveService())->weekdaysInMonth(Carbon::parse('2026-11-01')));
    }
}