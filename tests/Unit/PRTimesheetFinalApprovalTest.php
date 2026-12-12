<?php

namespace Tests\Unit;

use App\Models\PRTimesheet;
use PHPUnit\Framework\TestCase;

class PRTimesheetFinalApprovalTest extends TestCase
{
    public function test_both_final_approval_levels_report_the_snapshot_time(): void
    {
        foreach (['l1', 'l2'] as $level) {
            $timesheet = new PRTimesheet;
            $timesheet->setRawAttributes([
                'final_approval_level' => $level,
                'final_approved_at' => '2026-12-12 10:11:12.123456',
                'level2_approved_at' => $level === 'l2' ? '2026-12-12 10:11:12' : null,
            ], true);

            $this->assertSame('2026-12-12 10:11:12.123456 +00:00', $timesheet->approvedAt()?->format('Y-m-d H:i:s.u P'));
        }
    }

    public function test_legacy_approval_date_remains_available(): void
    {
        $timesheet = (new PRTimesheet)->setDateFormat('Y-m-d H:i:s');
        $timesheet->setRawAttributes(['level2_approved_at' => '2026-12-12 10:11:12'], true);

        $this->assertSame('2026-12-12 10:11:12', $timesheet->approvedAt()?->format('Y-m-d H:i:s'));
        $this->assertFalse($timesheet->hasSignedFinalPdf());
    }

    public function test_binary_signature_is_hidden_from_timesheet_json(): void
    {
        $timesheet = new PRTimesheet;
        $timesheet->setRawAttributes([
            'id' => 42,
            'pdf_path' => 'pr-timesheets/final/synthetic.pdf',
            'final_signature_png' => "\x89PNG",
        ], true);

        $this->assertTrue($timesheet->hasSignedFinalPdf());
        $this->assertArrayNotHasKey('final_signature_png', $timesheet->toArray());
    }
}
