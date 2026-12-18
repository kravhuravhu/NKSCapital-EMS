<?php

namespace Tests\Unit;

use App\Services\LeaveProofClock;
use App\Services\WorkingDayService;
use Carbon\Carbon;
use Tests\TestCase;

class LeaveProofClockTest extends TestCase
{
    public function test_schedule_is_in_sast_even_when_storage_is_utc(): void
    {
        config(['app.timezone' => 'UTC']);
        $clock = new LeaveProofClock(new class extends WorkingDayService {
            public function holidaysForYear(int $year): array
            {
                return self::statutoryForYear($year);
            }
        });
        $end = Carbon::parse('2026-12-23', 'UTC');
        $this->assertSame('2026-12-24 08:00', $clock->returnAt($end)->format('Y-m-d H:i'));
        $this->assertSame('2026-12-29 11:00', $clock->deadline($end, $end)->format('Y-m-d H:i'));
        $this->assertSame('2027-01-06 11:00', $clock->deadline($end, Carbon::parse('2026-12-31 16:00', 'UTC'))->format('Y-m-d H:i'));

        foreach (['24 05:59', '25 06:00', '26 12:00', '27 12:00', '28 15:00'] as $time) {
            $this->assertNull($clock->slot(Carbon::parse("2026-12-{$time}", 'UTC')));
        }
        foreach (['06:01' => '06:00', '10:33' => '10:00', '14:59' => '14:00'] as $time => $expected) {
            $this->assertSame($expected, $clock->slot(Carbon::parse("2026-12-28 {$time}", 'UTC'))->format('H:i'));
        }
    }
}
