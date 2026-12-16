<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\TimesheetPublication;
use App\Services\ClientTimesheetPdf;
use App\Support\RoleCheck;
use Illuminate\Support\Facades\Hash;
use App\Services\ClientTimesheetLayout;
use App\Support\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class TimesheetDesignerController extends Controller
{
    private const UNAVAILABLE = 'Draft storage is unavailable. Check the Patch 021 migration before editing.';

    public function show(?int $clientId = null)
    {
        $clients = Client::where('is_active', true)->where('status', 'active')
            ->orderBy('company_name')->pluck('company_name', 'id');
        $draft = $error = null;
        if (! Schema::hasTable('client_timesheet_drafts')) {
            $error = self::UNAVAILABLE;
        } elseif ($clientId !== null) {
            abort_unless($clients->has($clientId), 404);
            $result = Api::get("/client/{$clientId}/timesheet-draft");
            if (! $result['ok']) {
                $error = 'Could not load this draft. Refresh the page or sign in again.';
            } elseif (($result['data']['schema_version'] ?? null) !== ClientTimesheetLayout::VERSION
                || (int) ($result['data']['client_id'] ?? 0) !== $clientId) {
                $error = 'This draft cannot be edited with this designer version.';
            } else {
                $draft = $result['data'];
                $draft['history'] = TimesheetPublication::history($clientId);
                $draft['published'] = TimesheetPublication::revisions([$clientId])[$clientId] ?? null;
            }
        }

        return response()->view('admin.timesheet-designer', compact('clients', 'clientId', 'draft', 'error'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $clientId)
    {
        if (! Schema::hasTable('client_timesheet_drafts')) {
            return response()->json(['message' => self::UNAVAILABLE], 503);
        }
        $result = Api::put("/client/{$clientId}/timesheet-draft",
            $request->only('password', 'revision', 'schema_version', 'settings', 'logo_upload', 'remove_logo', 'watermark_upload', 'remove_watermark'));
        if (! $result['ok']) {
            $message = match ($result['status']) {
                409 => 'The draft changed or this client is inactive. Your edits remain here. Reload to discard them and check the latest version.',
                422 => collect($result['errors'])->flatten()->first() ?: 'Review the layout settings and try again.',
                429 => 'Too many attempts. Please wait one minute before saving again.',
                default => 'Save could not be confirmed. Check your session and reload before retrying.',
            };

            $payload = ['message' => $message];
            if ($result['status'] === 422) {
                $payload['field'] = isset($result['errors']['password']) ? 'password' : 'layout';
            }

            return response()->json($payload, $result['status'] >= 400 ? $result['status'] : 502);
        }

        return response()->json(['revision' => $result['data']['revision']]);
    }

    public function preview(Request $request, int $clientId)
    {
        abort_unless(RoleCheck::has($request->user(), ['admin', 'super_admin']), 403);
        if ($request->has('event')) {
            $event = $request->validate(['event'=>'required|integer|min:1'])['event'];
            $row = TimesheetPublication::archived($clientId, (int) $event);
            $pdf = ClientTimesheetPdf::sample($row, (int) $row->revision, true);
        } else {
            $revision = (int) $request->validate(['revision' => 'required|integer|min:1'])['revision'];
            $pdf = ClientTimesheetPdf::sample(TimesheetPublication::draft($clientId, $revision), $revision);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="timesheet-preview.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function publish(Request $request, int $clientId)
    {
        $user = $request->user();
        abort_unless(RoleCheck::has($user, ['admin', 'super_admin']), 403);
        $input = $request->validate(['revision' => 'required|integer|min:1', 'password' => 'required|string',
            'expected'=>'required|integer|min:0', 'restore'=>'nullable|integer|min:1']);
        if (! Hash::check($input['password'], $user->password)) {
            return response()->json(['field' => 'password', 'message' => 'Incorrect password. Enter the password for the signed-in account.'], 422);
        }
        TimesheetPublication::publish($clientId, (int) $input['revision'], $user->id,
            (int) $input['expected'], isset($input['restore']) ? (int) $input['restore'] : null);

        $history = TimesheetPublication::history($clientId);

        return response()->json(['revision' => (int) $history[0]->revision, 'history'=>$history]);
    }
}
