<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class PortalBadges
{
    public static function for(User $user): array
    {
        $data = Cache::remember(
            'portal-badges:' . $user->id,
            15,
            function () {
                $response = Api::get('/dashboard/pending-counts');

                return ($response['ok'] && is_array($response['data'])) ? $response['data'] : [];
            }
        );

        if (! $data) {
            return [];
        }

        return [
            'l1_pending'    => $data['l1_approvals']         ?? 0,
            'l2_pending'    => $data['l2_approvals']         ?? 0,
            'leave_pending' => $data['team_leave_requests']  ?? 0,
            'half_day_pending' => $data['half_day_notices']    ?? 0,
            'contract'      => $data['contract_expiring']    ?? 0,
            'overdue'       => $data['overdue_assets']       ?? 0,
            'notifications' => $data['unread_notifications'] ?? 0,
        ];
    }
}
