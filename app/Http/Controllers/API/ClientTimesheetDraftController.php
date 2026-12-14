<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\AuditService;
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
        return response()->json(['status' => 'success', 'data' => [
            'client_id' => $client->id,
            'revision' => (int) ($draft->revision ?? 0),
            'schema_version' => (int) ($draft->schema_version ?? Layout::VERSION),
            'settings' => $draft
                ? json_decode($draft->settings, true, 512, JSON_THROW_ON_ERROR)
                : Layout::defaults($client->company_name),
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
            'updated_by' => ['missing'],
            'schema_version' => ['required', 'integer', 'in:'.Layout::VERSION],
        ]);
        $input = Layout::validate($request->all());
        $actor = $request->user();
        if (! Hash::check($request->input('password'), $actor->password)) {
            AuditService::logWarning('TIMESHEET_DRAFT_PASSWORD_FAILED', self::TABLE, $clientId, ['actor_id' => $actor->id]);
            abort(422, 'Password is incorrect.');
        }

        return DB::transaction(function () use ($clientId, $actor, $input) {
            // Lock the parent even on the first save, when no draft exists yet.
            $client = Client::lockForUpdate()->findOrFail($clientId);
            abort_unless($client->is_active && $client->status === 'active', 409, 'Client is inactive.');
            $query = DB::table(self::TABLE)->where('client_id', $clientId);
            $old = (clone $query)->lockForUpdate()->first();
            abort_if($old && (int) $old->schema_version !== Layout::VERSION, 409, 'Unsupported layout version.');
            abort_if((int) ($old->revision ?? 0) !== $input['revision'], 409, 'Draft changed. Reload before saving.');

            $revision = $input['revision'] + 1;
            $values = [
                'settings' => json_encode($input['settings'], JSON_THROW_ON_ERROR),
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
                ['revision' => $input['revision']], ['revision' => $revision], $actor->id);

            return $this->responseFor($client, $query->first());
        });
    }
}
