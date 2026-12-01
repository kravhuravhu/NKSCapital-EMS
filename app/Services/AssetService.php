<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetCustodyHistory;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AssetService
{
    /**
     * Register a new asset.
     */
    public function registerAsset(array $data, User $actor): Asset
    {
        return DB::transaction(function () use ($data, $actor) {
            $asset = Asset::create([
                'asset_tag' => $data['asset_tag'],
                'serial_number' => $data['serial_number'] ?? null,
                'model' => $data['model'],
                'manufacturer' => $data['manufacturer'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? null,
                'purchase_price' => $data['purchase_price'] ?? null,
                'warranty_expiry' => $data['warranty_expiry'] ?? null,
                'condition' => $data['condition'] ?? 'good',
                'status' => 'available',
                'location' => $data['location'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditService::log(
                action: 'ASSET_REGISTERED',
                tableName: 'assets',
                recordId: $asset->id,
                newValues: $asset->toArray(),
                logType: 'success'
            );

            return $asset;
        });
    }

    /**
     * Loan an asset to an employee.
     */
    public function loanAsset(Asset $asset, User $assignee, array $data, User $actor): AssetCustodyHistory
    {
        return DB::transaction(function () use ($asset, $assignee, $data, $actor) {
            // Lock the row so two people cannot loan the same asset at the same moment
            $asset = Asset::lockForUpdate()->findOrFail($asset->id);

            if ($asset->status !== 'available') {
                throw new \RuntimeException("Asset is not available (status: {$asset->status}).");
            }

            if (! $assignee->is_active) {
                throw new \RuntimeException('Assets can only be loaned to active employees.');
            }

            $checkoutDate = isset($data['checkout_date'])
                ? Carbon::parse($data['checkout_date'])
                : now();

            $expectedReturn = isset($data['expected_return_date'])
                ? Carbon::parse($data['expected_return_date'])
                : null;

            if ($expectedReturn && $expectedReturn->copy()->startOfDay()->lt($checkoutDate->copy()->startOfDay())) {
                throw new \RuntimeException('The expected return date cannot be before the checkout date.');
            }

            $history = AssetCustodyHistory::create([
                'asset_id' => $asset->id,
                'assigned_to_id' => $assignee->id,
                'checkout_date' => $checkoutDate,
                'expected_return_date' => $expectedReturn,
                'checkout_condition' => $data['checkout_condition'] ?? $asset->condition,
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $asset->update([
                'status' => 'loaned',
                'current_assignee_id' => $assignee->id,
                'location' => $data['location'] ?? $asset->location,
                'overdue_notification_level' => 0,
                'last_overdue_notified_at' => null,
            ]);

            AuditService::log(
                action: 'ASSET_LOANED',
                tableName: 'assets',
                recordId: $asset->id,
                oldValues: ['status' => 'available'],
                newValues: [
                    'status' => 'loaned',
                    'assigned_to' => $assignee->id,
                    'checkout_date' => $checkoutDate->toDateString(),
                    'expected_return_date' => $expectedReturn?->toDateString(),
                    'custody_history_id' => $history->id,
                ],
                logType: 'success'
            );

            // Notify assignee
            Notification::create([
                'user_id' => $assignee->id,
                'type' => 'ASSET_LOANED',
                'title' => 'Asset Loaned to You',
                'message' => "Asset {$asset->asset_tag} ({$asset->model}) has been loaned to you. Expected return: " .
                             ($expectedReturn ? $expectedReturn->format('d M Y') : 'N/A'),
                'reference_id' => $asset->id,
                'reference_type' => Asset::class,
            ]);

            return $history;
        });
    }

    /**
     * Return a loaned asset.
     */
    public function returnAsset(Asset $asset, array $data, User $actor): AssetCustodyHistory
    {
        return DB::transaction(function () use ($asset, $data, $actor) {
            $activeLoan = $asset->activeLoan()->first();

            if (!$activeLoan) {
                throw new \RuntimeException('No active loan found for this asset.');
            }

            $returnDate = isset($data['actual_return_date'])
                ? Carbon::parse($data['actual_return_date'])
                : now();

            $returnCondition = $data['return_condition'] ?? $asset->condition;
            $needsRepair = in_array($returnCondition, ['damaged', 'poor', 'for_repair']);

            $activeLoan->update([
                'actual_return_date' => $returnDate,
                'return_condition' => $returnCondition,
                'damage_photo' => $data['damage_photo_path'] ?? null,
                'damage_photo_hash' => $data['damage_photo_hash'] ?? null,
                'repair_priority' => $data['repair_priority'] ?? null,
                'notes' => $data['notes'] ?? null,
                'returned_to_location' => $data['returned_to_location'] ?? $asset->location,
            ]);

            $newStatus = $needsRepair ? 'repair_requested' : 'available';

            $asset->update([
                'status' => $newStatus,
                'current_assignee_id' => null,
                'condition' => $returnCondition,
                'location' => $data['returned_to_location'] ?? $asset->location,
                'overdue_notification_level' => 0,
                'last_overdue_notified_at' => null,
            ]);

            AuditService::log(
                action: $needsRepair ? 'ASSET_RETURNED_DAMAGED' : 'ASSET_RETURNED',
                tableName: 'assets',
                recordId: $asset->id,
                oldValues: ['status' => 'loaned'],
                newValues: [
                    'status' => $newStatus,
                    'return_condition' => $returnCondition,
                    'actual_return_date' => $returnDate->toDateString(),
                    'custody_history_id' => $activeLoan->id,
                    'needs_repair' => $needsRepair,
                ],
                logType: 'success'
            );

            return $activeLoan->fresh();
        });
    }

    /**
     * Request repair for an asset.
     */
    public function requestRepair(Asset $asset, array $data, User $actor): Asset
    {
        return DB::transaction(function () use ($asset, $data, $actor) {
            $oldStatus = $asset->status;

            $asset->update([
                'status' => 'repair_requested',
                'condition' => 'for_repair',
                'notes' => trim(($asset->notes ?? '') . "\n[" . now()->toDateString() . "] Repair: " . ($data['issue_description'] ?? 'N/A')),
            ]);

            // Attach to current custody record or create a new one
            $activeLoan = $asset->activeLoan()->first();
            if ($activeLoan) {
                $activeLoan->update([
                    'return_condition' => 'for_repair',
                    'repair_priority' => $data['urgency'] ?? 'medium',
                    'damage_photo' => $data['damage_photo_path'] ?? $activeLoan->damage_photo,
                    'damage_photo_hash' => $data['damage_photo_hash'] ?? $activeLoan->damage_photo_hash,
                    'notes' => $data['issue_description'] ?? $activeLoan->notes,
                ]);
            }

            AuditService::log(
                action: 'ASSET_REPAIR_REQUESTED',
                tableName: 'assets',
                recordId: $asset->id,
                oldValues: ['status' => $oldStatus, 'condition' => 'good'],
                newValues: [
                    'status' => 'repair_requested',
                    'condition' => 'for_repair',
                    'urgency' => $data['urgency'] ?? 'medium',
                    'issue_description' => $data['issue_description'] ?? null,
                    'reported_by' => $actor->id,
                ],
                logType: 'warning'
            );

            // Notify managers/admins
            $this->notifyManagersAndAdmins(
                $actor,
                'ASSET_REPAIR_REQUESTED',
                'Asset Repair Requested',
                "Asset {$asset->asset_tag} ({$asset->model}) has a repair request. Urgency: " . ($data['urgency'] ?? 'medium'),
                $asset
            );

            return $asset->fresh();
        });
    }

    /**
     * Flag overdue assets and escalate.
     * Called by scheduled job.
     */
    public function escalateOverdue(): array
    {
        $result = ['level3' => 0, 'level7' => 0, 'level14' => 0, 'former_employee' => 0];
        $now = now();

        $overdueAssets = Asset::overdue()->get();

        foreach ($overdueAssets as $asset) {
            $days = $asset->daysOverdue();
            $level = (int) $asset->overdue_notification_level;

            if ($days >= 14 && $level < 14) {
                $this->escalateAsset($asset, 14, $days);
                $result['level14']++;
            } elseif ($days >= 7 && $level < 7) {
                $this->escalateAsset($asset, 7, $days);
                $result['level7']++;
            } elseif ($days >= 3 && $level < 3) {
                $this->escalateAsset($asset, 3, $days);
                $result['level3']++;
            }
        }

        $result['former_employee'] = $this->flagFormerEmployeeAssets();

        return $result;
    }

    /**
     * Escalate a single asset to the given level.
     */
    protected function escalateAsset(Asset $asset, int $level, int $daysOverdue): void
    {
        $assignee = $asset->currentAssignee;
        $manager = $assignee?->manager;

        $title = match ($level) {
            14 => 'URGENT: Asset Overdue 14+ Days — Director Notified',
            7 => 'Asset Overdue 7 Days',
            default => 'Asset Overdue 3 Days',
        };

        $message = "Asset {$asset->asset_tag} ({$asset->model}) is overdue by {$daysOverdue} days. "
                 . "Assigned to: " . ($assignee?->full_name ?? 'N/A');

        $former = $assignee && ! $assignee->is_active;

        if ($former) {
            $message .= ' (former employee: the asset needs to be recovered)';
        }

        // Notify assignee (not someone who has left)
        if ($assignee && ! $former) {
            Notification::create([
                'user_id' => $assignee->id,
                'type' => "ASSET_OVERDUE_L{$level}",
                'title' => $title,
                'message' => $message,
                'reference_id' => $asset->id,
                'reference_type' => Asset::class,
            ]);
        }

        // Notify manager
        if ($manager) {
            Notification::create([
                'user_id' => $manager->id,
                'type' => "ASSET_OVERDUE_L{$level}_MANAGER",
                'title' => $title . ' (Team Member)',
                'message' => $message,
                'reference_id' => $asset->id,
                'reference_type' => Asset::class,
            ]);
        }

        // Director-level people hear at 14 days; for a former employee, the people who run assets hear at every level
        if ($level === 14 || $former) {
            $directors = $this->assetAdmins();
            foreach ($directors as $director) {
                Notification::create([
                    'user_id' => $director->id,
                    'type' => 'ASSET_OVERDUE_L14_DIRECTOR',
                    'title' => 'Director Alert: Asset Overdue 14+ Days',
                    'message' => $message,
                    'reference_id' => $asset->id,
                    'reference_type' => Asset::class,
                ]);
            }
        }

        $asset->update([
            'overdue_notification_level' => $level,
            'last_overdue_notified_at' => now(),
        ]);

        AuditService::log(
            action: "ASSET_OVERDUE_ESCALATED_L{$level}",
            tableName: 'assets',
            recordId: $asset->id,
            oldValues: ['overdue_notification_level' => $asset->getOriginal('overdue_notification_level')],
            newValues: [
                'overdue_notification_level' => $level,
                'days_overdue' => $daysOverdue,
                'assignee_id' => $assignee?->id,
            ],
            logType: 'warning'
        );
    }

    /** Active people who run assets. */
    protected function assetAdmins()
    {
        return User::whereIn('role', ['admin', 'super_admin', 'director', 'operational_manager'])->where('is_active', true)->get();
    }

    protected function notifyManagersAndAdmins(User $actor, string $type, string $title, string $message, ?Asset $asset = null): void
    {
        $recipients = $this->assetAdmins()->keyBy('id');

        // The holder's manager should know too, but not every manager in the company
        if ($asset?->currentAssignee?->manager_id && ($manager = User::where('is_active', true)->find($asset->currentAssignee->manager_id))) {
            $recipients->put($manager->id, $manager);
        }

        foreach ($recipients->except($actor->id) as $recipient) {
            Notification::create([
                'user_id' => $recipient->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'reference_id' => $asset?->id,
                'reference_type' => $asset ? Asset::class : null,
            ]);
        }
    }

    /**
     * Assets still held by someone who has left. Weekly nudge to the people who run assets,
     * because an open-ended loan never becomes "overdue" on its own.
     */
    public function flagFormerEmployeeAssets(?User $only = null): int
    {
        $assets = Asset::with('currentAssignee')
            ->whereIn('status', ['loaned', 'pending_return'])
            ->whereHas('currentAssignee', function ($q) use ($only) {
                $q->where('is_active', false);

                if ($only) {
                    $q->where('users.id', $only->id);
                }
            })
            ->get();

        $count = 0;

        foreach ($assets as $asset) {
            $key = 'asset-left:' . $asset->id . ':' . now()->format('o-\WW');

            if (Notification::where('group_key', $key)->exists()) {
                continue;
            }

            foreach ($this->assetAdmins() as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'ASSET_FORMER_EMPLOYEE',
                    'title' => 'Asset held by a former employee',
                    'message' => "Asset {$asset->asset_tag} ({$asset->model}) is still assigned to {$asset->currentAssignee->full_name}, who has left. Recover it, or mark it lost.",
                    'reference_id' => $asset->id,
                    'reference_type' => Asset::class,
                    'group_key' => $key,
                ]);
            }

            $count++;
        }

        return $count;
    }

    /** Write off an asset that cannot be recovered. Closes the loan and keeps the history. */
    public function markLost(Asset $asset, array $data, User $actor): Asset
    {
        return DB::transaction(function () use ($asset, $data, $actor) {
            $asset = Asset::lockForUpdate()->findOrFail($asset->id);

            if (! in_array($asset->status, ['loaned', 'pending_return'], true)) {
                throw new \RuntimeException('Only an asset that is on loan can be marked lost.');
            }

            $loan = $asset->activeLoan()->first();
            $holder = $asset->currentAssignee;
            $reason = $data['reason'];

            $loan?->update([
                'actual_return_date' => now()->toDateString(),
                'return_condition' => 'lost',
                'notes' => trim(($loan->notes ? $loan->notes . ' | ' : '') . 'Marked lost: ' . $reason),
            ]);

            $asset->update([
                'status' => 'lost',
                'current_assignee_id' => null,
                'overdue_notification_level' => 0,
                'last_overdue_notified_at' => null,
            ]);

            AuditService::log(
                action: 'ASSET_MARKED_LOST',
                tableName: 'assets',
                recordId: $asset->id,
                oldValues: ['status' => 'loaned', 'assignee_id' => $holder?->id],
                newValues: ['status' => 'lost', 'reason' => $reason],
                logType: 'warning'
            );

            $holderName = $holder?->full_name ?? 'unknown';
            $asset->setRelation('currentAssignee', $holder);

            $this->notifyManagersAndAdmins(
                $actor,
                'ASSET_LOST',
                'Asset written off as lost',
                "Asset {$asset->asset_tag} ({$asset->model}) was marked lost. Last held by {$holderName}. Reason: {$reason}",
                $asset
            );

            return $asset->fresh();
        });
    }

    /** Repair workflow: repair_requested or damaged -> maintenance -> available. */
    public function updateRepairStatus(Asset $asset, string $action, array $data, User $actor): Asset
    {
        return DB::transaction(function () use ($asset, $action, $data, $actor) {
            $asset = Asset::lockForUpdate()->findOrFail($asset->id);
            $old = $asset->status;

            if ($action === 'start') {
                if (! in_array($old, ['repair_requested', 'damaged'], true)) {
                    throw new \RuntimeException("An asset that is {$old} cannot go into maintenance.");
                }

                $asset->update(['status' => 'maintenance']);
            } elseif ($action === 'complete') {
                if (! in_array($old, ['repair_requested', 'damaged', 'maintenance'], true)) {
                    throw new \RuntimeException("An asset that is {$old} is not being repaired.");
                }

                $asset->update([
                    'status' => 'available',
                    'condition' => $data['condition'] ?? 'good',
                    'notes' => isset($data['notes']) ? trim(($asset->notes ? $asset->notes . "\n" : '') . $data['notes']) : $asset->notes,
                ]);
            } else {
                throw new \RuntimeException('Unknown repair action.');
            }

            AuditService::log(
                action: $action === 'start' ? 'ASSET_REPAIR_STARTED' : 'ASSET_REPAIR_COMPLETED',
                tableName: 'assets',
                recordId: $asset->id,
                oldValues: ['status' => $old],
                newValues: ['status' => $asset->status, 'condition' => $asset->condition],
                logType: 'success'
            );

            return $asset->fresh();
        });
    }
}
