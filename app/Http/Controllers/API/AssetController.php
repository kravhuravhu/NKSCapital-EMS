<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetCustodyHistory;
use App\Models\User;
use App\Services\AssetService;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
use App\Support\RoleCheck;
use App\Support\Access;

class AssetController extends Controller
{
    protected AssetService $assetService;

    public function __construct(AssetService $assetService)
    {
        $this->assetService = $assetService;
    }

    /**
     * POST /api/v1/asset/register
     */
    public function register(Request $request)
    {
        $user = Auth::user();
        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'asset_tag' => 'required|string|unique:assets,asset_tag',
            'serial_number' => 'nullable|string',
            'model' => 'required|string',
            'manufacturer' => 'nullable|string',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'warranty_expiry' => 'nullable|date',
            'condition' => 'nullable|in:new,good,fair,poor,damaged,obsolete,refurbished,for_repair',
            'location' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $asset = $this->assetService->registerAsset($request->all(), $user);

        return response()->json([
            'status' => 'success',
            'message' => 'Asset registered successfully',
            'data' => $asset
        ], 201);
    }

    /**
     * POST /api/v1/asset/loan
     */
    public function loan(Request $request)
    {
        $user = Auth::user();
        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'asset_id' => 'required|exists:assets,id',
            'assigned_to_id' => 'required|exists:users,id',
            'checkout_date' => 'nullable|date',
            'expected_return_date' => 'nullable|date|after_or_equal:checkout_date',
            'checkout_condition' => 'nullable|string',
            'location' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $asset = Asset::findOrFail($request->asset_id);
        $assignee = User::findOrFail($request->assigned_to_id);

        try {
            $history = $this->assetService->loanAsset($asset, $assignee, $request->all(), $user);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Asset loaned successfully',
            'data' => [
                'asset' => $asset->fresh(),
                'custody_history' => $history,
            ]
        ], 200);
    }

    /**
     * POST /api/v1/asset/return
     */
    public function returnAsset(Request $request)
    {
        $user = Auth::user();
        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'asset_id' => 'required|exists:assets,id',
            'actual_return_date' => 'nullable|date',
            'return_condition' => 'required|in:new,good,fair,poor,damaged,obsolete,refurbished,for_repair',
            'damage_photo' => 'nullable|file|mimes:jpg,jpeg,png|max:10240',
            'repair_priority' => 'nullable|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            'returned_to_location' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $asset = Asset::findOrFail($request->asset_id);

        $payload = $request->all();
        if ($request->hasFile('damage_photo')) {
            $file = $request->file('damage_photo');
            $filename = 'asset-damage-' . $asset->id . '-' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('asset-damage-photos', $filename, 'public');
            $payload['damage_photo_path'] = $path;
            $payload['damage_photo_hash'] = hash_file('sha256', $file->getRealPath());
        }

        try {
            $history = $this->assetService->returnAsset($asset, $payload, $user);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => $asset->fresh()->status === 'repair_requested'
                ? 'Asset returned - flagged for repair'
                : 'Asset returned successfully',
            'data' => [
                'asset' => $asset->fresh(),
                'custody_history' => $history,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/asset/overdue
     */
    public function overdue()
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['admin', 'super_admin', 'manager', 'director'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $query = Asset::with(['currentAssignee:id,first_name,last_name,employee_number,email'])->overdue();

        if (! Access::canAdministerAssets($user)) {
            Access::scopeToTeam($query, $user, 'leave', 'currentAssignee');
        }

        $assets = $query->get()
            ->map(function ($asset) {
                return [
                    'id' => $asset->id,
                    'asset_tag' => $asset->asset_tag,
                    'model' => $asset->model,
                    'status' => $asset->status,
                    'current_assignee' => $asset->currentAssignee,
                    'days_overdue' => $asset->daysOverdue(),
                    'expected_return_date' => $asset->activeLoan->first()?->expected_return_date?->toDateString(),
                    'overdue_notification_level' => $asset->overdue_notification_level,
                    'last_overdue_notified_at' => $asset->last_overdue_notified_at,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'count' => $assets->count(),
                'overdue_assets' => $assets,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/asset/track
     * Returns assets with optional status filter, personal asset filter
     * and custody history.
     */
    public function track(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'status' => 'nullable|string|max:255',
            'search' => 'nullable|string|max:255',
            'with_history' => 'nullable|boolean',
            'mine' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $allowedStatuses = [
            'loaned',
            'available',
            'maintenance',
            'retired',
            'lost',
            'damaged',
            'pending_return',
            'repair_requested',
        ];

        $statusInput = (string) $request->input('status', 'all');

        $requestedStatuses = array_values(array_filter(
            array_map('trim', explode(',', $statusInput)),
            fn ($s) => $s !== ''
        ));

        if (empty($requestedStatuses)) {
            $requestedStatuses = ['all'];
        }

        $invalid = array_diff(
            $requestedStatuses,
            array_merge(['all'], $allowedStatuses)
        );

        if (!empty($invalid)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid status values: ' . implode(', ', $invalid),
            ], 422);
        }

        $isAll = in_array('all', $requestedStatuses, true);
        $withHistory = $request->boolean('with_history');
        $mine = $request->boolean('mine');

        $query = Asset::with([
            'currentAssignee:id,first_name,last_name,employee_number,email,department',
            'activeLoan',
        ]);

        if ($withHistory) {
            $query->with([
                'custodyHistory.assignedTo:id,first_name,last_name,employee_number',
            ]);
        }

        // Apply status filtering.
        if (!$isAll) {
            $query->whereIn('status', $requestedStatuses);
        }

        // Personal asset filtering takes priority over privileged roles.
        if ($mine) {
            $query->where(function ($q) use ($user) {
                $q->where('current_assignee_id', $user->id)
                ->orWhereHas('custodyHistory', function ($qq) use ($user) {
                    $qq->where('assigned_to_id', $user->id);
                });
            });
        } else {
            // Normal access permissions.
            $isPrivileged = \App\Support\RoleCheck::has($user, [
                'admin',
                'super_admin',
                'manager',
                'director',
                'operational_manager',
            ]);

            if (!$isPrivileged) {
                $query->where(function ($q) use ($user) {
                    $q->where('current_assignee_id', $user->id)
                    ->orWhereHas('custodyHistory', function ($qq) use ($user) {
                        $qq->where('assigned_to_id', $user->id);
                    });
                });
            }
        }

        // Search filtering.
        if ($request->filled('search')) {
            $s = $request->search;

            $query->where(function ($q) use ($s) {
                $q->where('asset_tag', 'like', "%{$s}%")
                ->orWhere('serial_number', 'like', "%{$s}%")
                ->orWhere('model', 'like', "%{$s}%")
                ->orWhereHas('currentAssignee', function ($qq) use ($s) {
                    $qq->where('first_name', 'like', "%{$s}%")
                        ->orWhere('last_name', 'like', "%{$s}%")
                        ->orWhere('employee_number', 'like', "%{$s}%");
                });
            });
        }

        $rows = $query->orderByDesc('created_at')
            ->get()
            ->map(function ($asset) use ($withHistory) {
                $days = $asset->daysOverdue();

                $row = [
                    'id' => $asset->id,
                    'asset_tag' => $asset->asset_tag,
                    'model' => $asset->model,
                    'serial_number' => $asset->serial_number,
                    'manufacturer' => $asset->manufacturer,
                    'condition' => $asset->condition,
                    'status' => $asset->status,
                    'current_assignee' => $asset->currentAssignee,
                    'expected_return_date' => $asset->activeLoan
                        ->first()?->expected_return_date?->toDateString(),
                    'days_overdue' => $days > 0 ? $days : 0,
                    'is_overdue' => $days > 0,
                    'overdue_notification_level' => $asset->overdue_notification_level,
                ];

                if ($withHistory) {
                    $row['custody_history'] = $asset->custodyHistory
                        ->map(function ($h) {
                            return [
                                'id' => $h->id,
                                'checkout_date' => $h->checkout_date?->toDateString(),
                                'expected_return_date' => $h->expected_return_date?->toDateString(),
                                'actual_return_date' => $h->actual_return_date?->toDateString(),
                                'checkout_condition' => $h->checkout_condition,
                                'return_condition' => $h->return_condition,
                                'assigned_to' => $h->assignedTo?->only([
                                    'id',
                                    'first_name',
                                    'last_name',
                                    'employee_number',
                                ]),
                            ];
                        })
                        ->toArray();
                }

                return $row;
            });

        return response()->json([
            'status' => 'success',
            'data' => [
                'count' => $rows->count(),
                'status_filter' => $requestedStatuses,
                'mine' => $mine,
                'assets' => $rows,
                'loaned_assets' => $rows,
            ],
        ], 200);
    }

    /**
     * POST /api/v1/asset/repair/request
     */
    public function requestRepair(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'asset_id' => 'required|exists:assets,id',
            'issue_description' => 'required|string|max:1000',
            'urgency' => 'nullable|in:low,medium,high,critical',
            'damage_photo' => 'nullable|file|mimes:jpg,jpeg,png|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = Auth::user();
        $asset = Asset::findOrFail($request->asset_id);

        // The holder, their manager, or whoever runs assets
        if (! Access::canAdministerAssets($user)
            && $asset->current_assignee_id !== $user->id
            && ! ($asset->current_assignee_id && Access::canManageEmployee($user, $asset->current_assignee_id, 'leave'))) {
            return response()->json(['status' => 'error', 'message' => 'You can only request repair for assets assigned to you or your team.'], 403);
        }

        $payload = $request->all();
        if ($request->hasFile('damage_photo')) {
            $file = $request->file('damage_photo');
            $filename = 'asset-repair-' . $asset->id . '-' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('asset-damage-photos', $filename, 'public');
            $payload['damage_photo_path'] = $path;
            $payload['damage_photo_hash'] = hash_file('sha256', $file->getRealPath());
        }

        $asset = $this->assetService->requestRepair($asset, $payload, $user);

        return response()->json([
            'status' => 'success',
            'message' => 'Repair request submitted',
            'data' => $asset
        ], 200);
    }

    /**
     * GET /api/v1/asset/history/{assetId}
     */
    public function history($assetId)
    {
        $user = Auth::user();
        $asset = Asset::with([
            'custodyHistory.assignedTo:id,first_name,last_name,employee_number,email',
            'custodyHistory.creator:id,first_name,last_name',
        ])->findOrFail($assetId);

        if (! Access::canAdministerAssets($user)
            && $asset->current_assignee_id !== $user->id
            && ! ($asset->current_assignee_id && Access::canManageEmployee($user, $asset->current_assignee_id, 'leave'))) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'asset' => $asset->only([
                    'id', 'asset_tag', 'serial_number', 'model', 'manufacturer',
                    'condition', 'status', 'location', 'purchase_date', 'warranty_expiry',
                ]),
                'custody_history' => $asset->custodyHistory,
            ]
        ], 200);
    }

    /**
     * GET /api/v1/asset/report
     */
    public function report(Request $request)
    {
        $user = Auth::user();
        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'format' => 'nullable|in:json,csv',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $stats = [
            'total' => Asset::count(),
            'available' => Asset::where('status', 'available')->count(),
            'loaned' => Asset::where('status', 'loaned')->count(),
            'in_repair' => Asset::whereIn('status', ['repair_requested', 'maintenance'])->count(),
            'retired' => Asset::where('status', 'retired')->count(),
            'lost' => Asset::where('status', 'lost')->count(),
            'overdue' => Asset::overdue()->count(),
            'total_value' => (float) Asset::sum('purchase_price'),
        ];

        $byCondition = Asset::selectRaw('`condition`, COUNT(*) as count')
            ->groupBy('condition')
            ->pluck('count', 'condition');

        $data = [
            'generated_at' => now()->format('Y-m-d H:i:s'),
            'stats' => $stats,
            'by_condition' => $byCondition,
            'overdue_assets' => Asset::with('currentAssignee:id,first_name,last_name,employee_number')
                ->overdue()
                ->get()
                ->map(fn ($a) => [
                    'asset_tag' => $a->asset_tag,
                    'model' => $a->model,
                    'assignee' => $a->currentAssignee?->full_name,
                    'days_overdue' => $a->daysOverdue(),
                ]),
        ];

        AuditService::log(
            action: 'ASSET_REPORT_GENERATED',
            tableName: 'assets',
            recordId: 0,
            newValues: ['format' => $request->format ?? 'json'],
            logType: 'success'
        );

        if ($request->format === 'csv') {
            $csv = "Category,Value\n";
            foreach ($stats as $k => $v) {
                $csv .= "{$k},{$v}\n";
            }
            $path = 'reports/asset-report-' . time() . '.csv';
            Storage::disk('public')->put($path, $csv);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'download_url' => Storage::url($path),
                    'filename' => basename($path),
                ]
            ], 200);
        }

        return response()->json(['status' => 'success', 'data' => $data], 200);
    }

    /**
     * GET /api/v1/asset/list
     * Paginated inventory listing with filters. Admin/manager read access.
     */
    public function listAssets(Request $request)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['admin', 'super_admin', 'manager', 'director'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $query = Asset::with([
            'currentAssignee:id,first_name,last_name,employee_number,email,department',
            'activeLoan' => fn ($q) => $q->orderBy('checkout_date', 'desc'),
        ]);

        if (! Access::canAdministerAssets($user)) {
            Access::scopeToTeam($query, $user, 'leave', 'currentAssignee');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('condition')) {
            $query->where('condition', $request->condition);
        }
        if ($request->boolean('is_overdue')) {
            $query->overdue();
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('asset_tag', 'like', "%{$s}%")
                ->orWhere('serial_number', 'like', "%{$s}%")
                ->orWhere('model', 'like', "%{$s}%")
                ->orWhere('manufacturer', 'like', "%{$s}%")
                ->orWhereHas('currentAssignee', function ($qq) use ($s) {
                    $qq->where('first_name', 'like', "%{$s}%")
                        ->orWhere('last_name', 'like', "%{$s}%")
                        ->orWhere('employee_number', 'like', "%{$s}%");
                });
            });
        }

        $assets = $query->orderByDesc('created_at')->paginate($request->per_page ?? 20);

        // decorate each row with the computed days-overdue so the UI does not re-derive it
        $assets->getCollection()->transform(function ($asset) {
            $asset->days_overdue = $asset->daysOverdue();
            $asset->is_overdue = $asset->days_overdue > 0;
            return $asset;
        });

        return response()->json([
            'status' => 'success',
            'data' => $assets,
        ], 200);
    }

    /**
     * POST /api/v1/asset/mark-lost/{id}
     * Write off an asset that cannot be recovered (for example after the holder has left).
     */
    public function markLost(Request $request, $id)
    {
        $user = Auth::user();

        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), ['reason' => 'required|string|max:500']);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        try {
            $asset = $this->assetService->markLost(Asset::findOrFail($id), $request->only('reason'), $user);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'message' => 'Asset marked as lost', 'data' => $asset], 200);
    }

    /**
     * POST /api/v1/asset/repair-status/{id}   body: action = start | complete, condition?, notes?
     * Without this an asset sent for repair could never become available again.
     */
    public function repairStatus(Request $request, $id)
    {
        $user = Auth::user();

        if (! Access::canAdministerAssets($user)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'action' => 'required|in:start,complete',
            'condition' => 'nullable|in:new,good,fair,refurbished',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        try {
            $asset = $this->assetService->updateRepairStatus(Asset::findOrFail($id), $request->action, $request->only('condition', 'notes'), $user);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => $request->action === 'start' ? 'Asset is now in maintenance' : 'Repair complete. The asset is available again.',
            'data' => $asset,
        ], 200);
    }

    /**
     * PUT /api/v1/asset/update/{id}
     * Admin correction of asset metadata (not loan state - use loan/return).
     */
    public function updateAsset(Request $request, $id)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['admin', 'super_admin', 'director'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $asset = Asset::find($id);
        if (!$asset) {
            return response()->json(['status' => 'error', 'message' => 'Asset not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'model' => 'sometimes|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'serial_number' => 'nullable|string|max:255',
            'condition' => 'sometimes|in:new,good,fair,poor,damaged,obsolete,refurbished,for_repair',
            'location' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'purchase_date' => 'nullable|date',
            'purchase_price' => 'nullable|numeric|min:0',
            'warranty_expiry' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $old = $asset->toArray();
        $asset->update($request->only([
            'model', 'manufacturer', 'serial_number', 'condition',
            'location', 'notes', 'purchase_date', 'purchase_price', 'warranty_expiry',
        ]));

        AuditService::log(
            action: 'ASSET_UPDATED',
            tableName: 'assets',
            recordId: $asset->id,
            oldValues: $old,
            newValues: $asset->fresh()->toArray(),
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Asset updated',
            'data' => $asset->fresh(),
        ], 200);
    }

    /**
     * POST /api/v1/asset/retire/{id}
     * Soft-delete via status=retired. Refuses if the asset is on loan.
     */
    public function retireAsset(Request $request, $id)
    {
        $user = Auth::user();
        if (!RoleCheck::has($user, ['admin', 'super_admin', 'director'])) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        $asset = Asset::find($id);
        if (!$asset) {
            return response()->json(['status' => 'error', 'message' => 'Asset not found'], 404);
        }

        if ($asset->activeLoan()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot retire an asset that is still on loan. Return it first.',
            ], 422);
        }

        $old = $asset->toArray();
        $asset->status = 'retired';
        $asset->current_assignee_id = null;
        $asset->save();

        AuditService::log(
            action: 'ASSET_RETIRED',
            tableName: 'assets',
            recordId: $asset->id,
            oldValues: $old,
            newValues: ['status' => 'retired'],
            logType: 'warning'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Asset retired',
        ], 200);
    }
}
