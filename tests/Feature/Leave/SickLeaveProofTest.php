<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

class SickLeaveProofTest extends SickLeaveCase
{
    private function proof(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('QA-appointment.pdf', "%PDF-1.4\nQA-appointment\n%%EOF");
    }

    public function test_portal_accepts_only_one_valid_proof_from_the_owner(): void
    {
        $leave = $this->applySick('2026-12-23');
        $this->approve($leave);
        $url = "/portal/employee/leave/{$leave->id}/proof";
        $this->actingAs($this->outsider, 'web')->post($url, ['attachment' => $this->proof()])->assertNotFound();
        $this->actingAs($this->employee->fresh(), 'web');
        $this->post($url, ['attachment' => UploadedFile::fake()->create('QA-test.txt', 1, 'text/plain')])
            ->assertSessionHas('proof_error');
        $this->post($url, ['attachment' => UploadedFile::fake()->create('QA-large.pdf', 10241, 'application/pdf')])
            ->assertSessionHas('proof_error');
        $this->assertNull($leave->fresh()->proof_uploaded_at);
        $this->post($url, ['attachment' => $this->proof()])
            ->assertRedirect(route('portal.employee.leave', ['request_id' => $leave->id]))
            ->assertSessionHas('proof_success');
        $leave->refresh();
        $this->assertNotNull($leave->proof_uploaded_at);
        $this->assertSame('approved_pending_proof', $leave->status);
        Storage::disk('local')->assertExists($leave->attachment_path);
        Storage::disk('public')->assertMissing($leave->attachment_path);
        $this->post($url, ['attachment' => $this->proof()])->assertSessionHas('proof_error');
        $this->assertSame($leave->attachment_path, $leave->fresh()->attachment_path);
    }

    public function test_appointment_proof_at_application_can_be_reviewed_immediately(): void
    {
        $leave = $this->applySick('2026-12-23', $this->proof());
        $this->assertSame('pending', $leave->status);
        Storage::disk('local')->assertExists($leave->attachment_path);
        Storage::disk('public')->assertMissing($leave->attachment_path);
        $url = "/api/v1/leave/{$leave->id}/attachment";
        Sanctum::actingAs($this->outsider, ['*']);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($this->manager, ['*']);
        $this->get($url)->assertOk();
        $this->approve($leave);
        $this->assertSame('approved', $leave->status);
        $this->assertNull($leave->proof_upload_deadline);
        $this->assertNotNull($leave->proof_approved_at);
        $this->assertEquals($this->manager->id, $leave->proof_approved_by);
        $this->assertSame(7.0, $this->employee->fresh()->getLeaveBalance('sick'));
    }

    public function test_owner_upload_and_scoped_review_do_not_charge_twice(): void
    {
        $leave = $this->applySick('2026-12-23');
        $this->approve($leave);
        $base = "/api/v1/leave/{$leave->id}";
        $this->postJson("$base/approve-proof")->assertUnprocessable();
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(9, 0));
        Sanctum::actingAs($this->makeUser(), ['*']);
        $this->postJson("$base/upload-attachment", ['attachment' => $this->proof()])->assertNotFound();
        $this->assertNull($leave->fresh()->proof_uploaded_at);

        Sanctum::actingAs($this->employee->fresh(), ['*']);
        $this->postJson("$base/upload-attachment", ['attachment' => $this->proof()])->assertOk();
        $leave->refresh();
        $this->assertNotNull($leave->proof_uploaded_at);
        $this->assertSame('approved_pending_proof', $leave->status);
        Storage::disk('local')->assertExists($leave->attachment_path);
        $this->postJson("$base/upload-attachment", ['attachment' => $this->proof()])->assertUnprocessable();
        $this->assertSame($leave->attachment_path, $leave->fresh()->attachment_path);
        $this->postJson("$base/approve-proof")->assertForbidden();
        Sanctum::actingAs($this->outsider, ['*']);
        $this->postJson("$base/approve-proof")->assertForbidden();

        Sanctum::actingAs($this->manager, ['*']);
        $this->postJson("$base/approve-proof")->assertOk();
        $leave->refresh();
        $this->assertSame('approved', $leave->status);
        $this->assertEquals($this->manager->id, $leave->proof_approved_by);
        $this->assertNotNull($leave->proof_approved_at);
        $this->assertSame(3, LeaveCalendar::where('leave_request_id', $leave->id)
            ->where('is_pending_proof', false)->where('is_approved', true)->count());
        $this->assertSame(7.0, $this->employee->fresh()->getLeaveBalance('sick'));
    }
}
