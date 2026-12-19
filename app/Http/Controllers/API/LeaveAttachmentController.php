<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\DB;
use App\Services\AuditService;
use App\Services\LeaveProofService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Support\RoleCheck;
use App\Support\Access;

class LeaveAttachmentController extends Controller
{
    protected LeaveProofService $proofService;

    public function __construct(LeaveProofService $proofService)
    {
        $this->proofService = $proofService;
    }

    public function uploadFromPortal(Request $request, int $leaveRequestId)
    {
        // Use the original multipart file and the same locked write as the API.
        $response = $this->upload($request, $leaveRequestId);
        $data = $response->getData(true);
        $redirect = redirect()->route('portal.employee.leave', ['request_id' => $leaveRequestId]);

        if (! $response->isSuccessful()) {
            return $redirect->with('proof_error', $data['errors']['attachment'][0]
                ?? $data['message'] ?? 'Upload failed. Please choose the document again.');
        }

        return $redirect->with('proof_success', $data['message']);
    }

    /**
     * POST /api/v1/leave/{leaveRequestId}/upload-attachment
     * Employee uploads proof after leave.
     */
    public function upload(Request $request, $leaveRequestId)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'attachment' => 'required|file|mimes:pdf,jpg,jpeg,png,zip|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $path = null;
        try {
            $leaveRequest = DB::transaction(function () use ($user, $leaveRequestId, $request, &$path) {
                $leave = LeaveRequest::where('user_id', $user->id)->lockForUpdate()->findOrFail($leaveRequestId);
                if ($leave->status !== 'approved_pending_proof' || $leave->proof_uploaded_at || $leave->attachment_path) {
                    return null;
                }

                $file = $request->file('attachment');
                $hash = hash_file('sha256', $file->getRealPath());
                $path = $file->store('leave-attachments', 'local');
                abort_unless($path && $hash, 500, 'Unable to save supporting document.');
                $this->proofService->markProofUploaded($leave, $path, $hash);
                AuditService::log(
                    action: 'LEAVE_PROOF_UPLOADED',
                    tableName: 'leave_requests',
                    recordId: $leave->id,
                    newValues: ['attachment_hash' => $hash],
                    logType: 'success'
                );

                return $leave->refresh();
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        if (!$leaveRequest) {
            return response()->json([
                'status' => 'error',
                'message' => 'This request is no longer waiting for an upload.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Proof uploaded successfully. Awaiting manager review.',
            'data' => [
                'leave_request_id' => $leaveRequest->id,
                'status' => $leaveRequest->status,
                'proof_uploaded_at' => $leaveRequest->proof_uploaded_at,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/leave/{leaveRequestId}/approve-proof
     * Manager approves proof → status becomes 'approved'.
     */
    public function approveProof(Request $request, $leaveRequestId)
    {
        $user = Auth::user();

        if (!RoleCheck::has($user, ['manager', 'director', 'admin', 'super_admin'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized to approve proof'
            ], 403);
        }

        return DB::transaction(function () use ($user, $leaveRequestId) {
            $leave = LeaveRequest::lockForUpdate()->findOrFail($leaveRequestId);
            if (!Access::canManageEmployee($user, $leave->user_id, 'leave')) {
                return response()->json(['status' => 'error', 'message' => 'This employee is not in your team.'], 403);
            }

            if ($leave->status !== 'approved_pending_proof' || !$leave->proof_uploaded_at
                || !$leave->attachment_path || !$this->proofDisk($leave)->exists($leave->attachment_path)) {
                return response()->json(['status' => 'error', 'message' => 'No proof is available for review.'], 422);
            }

            $this->proofService->approveProof($leave, $user);
            AuditService::log(
                action: 'LEAVE_PROOF_APPROVED',
                tableName: 'leave_requests',
                recordId: $leave->id,
                oldValues: ['status' => 'approved_pending_proof'],
                newValues: ['status' => 'approved', 'proof_approved_by' => $user->id]
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Proof approved. Leave fully approved.',
                'data' => $leave->fresh(),
            ]);
        });
    }

    private function proofDisk(LeaveRequest $leave)
    {
        // Only historical records may refer to a public file.
        $legacy = preg_match('~^leave-attachments/leave-(?:attachment|proof)-[0-9]+-[0-9]+\.[a-z0-9]+$~iD', $leave->attachment_path);
        return Storage::disk($legacy ? 'public' : 'local');
    }

    /**
     * GET /api/v1/leave/{id}/attachment
     * The employee who uploaded the proof, or a manager who may decide on that employee.
     */
    public function download($leaveRequestId)
    {
        $user = Auth::user();
        $leaveRequest = LeaveRequest::findOrFail($leaveRequestId);

        if ($user->id !== $leaveRequest->user_id
            && (!RoleCheck::has($user, ['manager', 'director', 'admin', 'super_admin'])
                || !Access::canManageEmployee($user, $leaveRequest->user_id, 'leave'))) {
            return response()->json(['status' => 'error', 'message' => 'Not allowed to view this proof.'], 403);
        }

        if (!$leaveRequest->attachment_path || !$this->proofDisk($leaveRequest)->exists($leaveRequest->attachment_path)) {
            return response()->json(['status' => 'error', 'message' => 'No proof file found for this request.'], 404);
        }

        return $this->proofDisk($leaveRequest)->download($leaveRequest->attachment_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * GET /api/v1/leave/{leaveRequestId}/proof-status
     */
    public function status($leaveRequestId)
    {
        $user = Auth::user();
        $leaveRequest = LeaveRequest::findOrFail($leaveRequestId);

        if ($user->id !== $leaveRequest->user_id
            && (!RoleCheck::has($user, ['manager', 'director', 'admin', 'super_admin'])
                || !Access::canManageEmployee($user, $leaveRequest->user_id, 'leave'))) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'leave_request_id' => $leaveRequest->id,
                'status' => $leaveRequest->status,
                'requires_proof' => $leaveRequest->requires_proof,
                'proof_uploaded_at' => $leaveRequest->proof_uploaded_at,
                'proof_upload_deadline' => $leaveRequest->proof_upload_deadline,
                'proof_reminder_count' => $leaveRequest->proof_reminder_count,
                'last_proof_reminder_at' => $leaveRequest->last_proof_reminder_at,
                'is_overdue' => $leaveRequest->isOverdueForProof(),
                'proof_approved_at' => $leaveRequest->proof_approved_at,
            ]
        ], 200);
    }
}
