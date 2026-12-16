<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\AuditService;
use App\Services\TimesheetLogo;
use App\Services\ClientTimesheetLayout as Layout;
use App\Support\RoleCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class ClientTimesheetDraftController extends Controller
{
    private const TABLE = 'client_timesheet_drafts';

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(RoleCheck::has($request->user(), ['admin', 'super_admin']), 403);
    }

    private function responseFor(Client $client, ?object $draft): JsonResponse
    {
        $settings = $draft
            ? json_decode($draft->settings, true, 512, JSON_THROW_ON_ERROR)
            : Layout::defaults($client->company_name);
        $logo = $settings['_header_logo'] ?? null;
        $watermark = $settings['_watermark_image'] ?? null;
        unset($settings['_header_logo'], $settings['_watermark_image']);

        return response()->json(['status' => 'success', 'data' => [
            'client_id' => $client->id,
            'revision' => (int) ($draft->revision ?? 0),
            'schema_version' => (int) ($draft->schema_version ?? Layout::VERSION),
            'settings' => $settings,
            'logo_data' => $logo,
            'watermark_data' => $watermark,
            'updated_at' => $draft->updated_at ?? null,
            'updated_by' => $draft->updated_by ?? null,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $clientId): JsonResponse
    {
        $this->authorizeAdmin($request);
        $client = Client::findOrFail($clientId);

        return $this->responseFor($client, DB::table(self::TABLE)->where('client_id', $clientId)->first());
    }

    public function save(Request $request, int $clientId): JsonResponse
    {
        $this->authorizeAdmin($request);
        $request->validate([
            'password' => ['required', 'string'],
            'client_id' => ['missing'],
            'logo_data' => ['missing'],
            'logo_upload' => ['sometimes', 'required', 'string', 'max:1398104', 'prohibits:remove_logo'],
            'remove_logo' => ['sometimes', 'boolean'],
            'watermark_data' => ['missing'],
            'watermark_upload' => ['sometimes', 'required', 'string', 'max:1398104', 'prohibits:remove_watermark'],
            'remove_watermark' => ['sometimes', 'boolean'],
            'updated_by' => ['missing'],
            'schema_version' => ['required', 'integer', 'in:'.Layout::VERSION],
        ]);
        $input = Layout::validate($request->all());
        $actor = $request->user();
        if (! Hash::check($request->input('password'), $actor->password)) {
            AuditService::logWarning('TIMESHEET_DRAFT_PASSWORD_FAILED', self::TABLE, $clientId, ['actor_id' => $actor->id]);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => ['Incorrect password. Enter the password for the signed-in account.'],
            ]);
        }

        $remove = $request->boolean('remove_logo');
        $replacement = $request->has('logo_upload')
            ? TimesheetLogo::normalize($request->input('logo_upload')) : null;

        $removeMark = $request->boolean('remove_watermark');
        $newMark = $request->has('watermark_upload')
            ? TimesheetLogo::normalize($request->input('watermark_upload'), 'watermark_upload') : null;

        return DB::transaction(function () use ($clientId, $actor, $input, $remove, $replacement, $removeMark, $newMark) {
            // Lock the parent even on the first save, when no draft exists yet.
            $client = Client::lockForUpdate()->findOrFail($clientId);
            abort_unless($client->is_active && $client->status === 'active', 409, 'Client is inactive.');
            $query = DB::table(self::TABLE)->where('client_id', $clientId);
            $old = (clone $query)->lockForUpdate()->first();
            abort_if($old && (int) $old->schema_version !== Layout::VERSION, 409, 'Unsupported layout version.');
            abort_if((int) ($old->revision ?? 0) !== $input['revision'], 409, 'Draft changed. Reload before saving.');

            $previous = $old ? json_decode($old->settings, true, 512, JSON_THROW_ON_ERROR) : [];
            $settings = $input['settings'];
            $logo = $remove ? null : ($replacement ?? $previous['_header_logo'] ?? null);
            if ($logo !== null) {
                $settings['_header_logo'] = $logo;
            }
            // Hiding an image or switching to text must not discard it.
            $mark = $removeMark ? null : ($newMark ?? $previous['_watermark_image'] ?? null);
            if ($mark !== null) {
                $settings['_watermark_image'] = $mark;
            } elseif ($settings['watermark']['type'] === 'image') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'watermark_upload' => 'Select a watermark image or choose Text or None.',
                ]);
            }
            $revision = $input['revision'] + 1;
            $values = [
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'schema_version' => Layout::VERSION,
                'revision' => $revision,
                'updated_by' => $actor->id,
                'updated_at' => now(),
            ];
            if ($old) {
                $query->update($values);
            } else {
                $query->insert($values + ['client_id' => $clientId, 'created_at' => now()]);
            }
            AuditService::log('TIMESHEET_DRAFT_SAVED', self::TABLE, $clientId,
                ['revision' => $input['revision']], ['revision' => $revision,
                    'watermark_action' => $removeMark ? 'remove' : ($newMark ? 'upload' : 'keep'),
                    'logo_action' => $remove ? 'remove' : ($replacement ? 'upload' : 'keep')], $actor->id);

            return $this->responseFor($client, $query->first());
        });
    }
}
