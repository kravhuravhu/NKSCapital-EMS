<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use App\Jobs\SendNotificationEmail;
use Illuminate\Support\Facades\Route;

class Notification extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'channel',
        'category',
        'priority',
        'title',
        'message',
        'action_url',
        'action_label',
        'reference_id',
        'reference_type',
        'group_key',
        'is_read',
        'read_at',
        'delivered_at',
        'sent_at',
        'failed_at',
        'failure_reason',
        'dismissible',
        'total_weekend_holiday_hours',
        'expires_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'dismissible' => 'boolean',
        'read_at' => 'datetime',
        'delivered_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
        'total_weekend_holiday_hours' => 'decimal:2',
        'expires_at' => 'datetime',
    ];

    /** Where a notification of each type should take the reader: [route name, button label]. */
    private const DESTINATIONS = [
        'TIMESHEET_PENDING_L1' => ['portal.manager.pending-l1', 'Review timesheet'],
        'TIMESHEET_PENDING_L2' => ['portal.director.pending-l2', 'Review timesheet'],
        'TIMESHEET_APPROVED' => ['portal.employee.timesheet', 'View timesheet'],
        'TIMESHEET_L1_APPROVED' => ['portal.employee.timesheet', 'View timesheet'],
        'TIMESHEET_L1_REJECTED' => ['portal.employee.timesheet', 'Fix timesheet'],
        'TIMESHEET_L2_REJECTED' => ['portal.employee.timesheet', 'Fix timesheet'],
        'TIMESHEET_OVERRIDE_APPROVED' => ['portal.employee.timesheet', 'View timesheet'],
        'TIMESHEET_SUBMITTED' => ['portal.employee.timesheet', 'View timesheet'],
        'TIMESHEET_RECALLED' => ['portal.manager.pending-l1', 'Open approvals'],
        'TIMESHEET_LEAVE_CONFLICT' => ['portal.employee.timesheet', 'Fix timesheet'],
        'TIMESHEET_LEAVE_STALE' => ['portal.employee.timesheet', 'Open timesheet'],
        'LEAVE_PENDING' => ['portal.manager.pending-leave', 'Review request'],
        'LEAVE_CANCELLED' => ['portal.manager.pending-leave', 'Open leave'],
        'LEAVE_PROOF_UPLOADED' => ['portal.manager.pending-leave', 'Review proof'],
        'LEAVE_SUBMITTED' => ['portal.employee.leave', 'View request'],
        'LEAVE_AUTO_APPROVED' => ['portal.employee.leave', 'View leave'],
        'LEAVE_APPROVED' => ['portal.employee.leave', 'View leave'],
        'LEAVE_APPROVED_PENDING_PROOF' => ['portal.employee.leave', 'Upload proof'],
        'LEAVE_PARTIALLY_APPROVED' => ['portal.employee.leave', 'View leave'],
        'LEAVE_PARTIALLY_APPROVED_PENDING_PROOF' => ['portal.employee.leave', 'Upload proof'],
        'LEAVE_REJECTED' => ['portal.employee.leave', 'View request'],
        'LEAVE_HOLD' => ['portal.employee.leave', 'View request'],
        'LEAVE_PROOF_APPROVED' => ['portal.employee.leave', 'View leave'],
        'PS_TIMESHEET_SENT' => ['portal.employee.timesheet', 'View timesheet'],
        'PAYROLL_READY' => ['portal.director.payroll-export', 'Open payroll export'],
        'OVERTIME_REQUESTED' => ['portal.manager.overtime-approvals', 'Review overtime'],
        'OVERTIME_APPROVED' => ['portal.employee.timesheet', 'Open timesheet'],
        'OVERTIME_REJECTED' => ['portal.employee.timesheet', 'Open timesheet'],
        'OVERTIME_REVOKED' => ['portal.employee.timesheet', 'Open timesheet'],
        'HALF_DAY_REQUESTED' => ['portal.manager.half-day-notices', 'Review half-day'],
        'HALF_DAY_APPROVED' => ['portal.employee.leave', 'View leave'],
        'HALF_DAY_REJECTED' => ['portal.employee.leave', 'View leave'],
        'LEAVE_CONVERTED_TO_UNPAID' => ['portal.employee.leave', 'View leave'],
        'LEAVE_CONVERTED_TO_UNPAID_MANAGER' => ['portal.manager.pending-leave', 'Open leave'],
        'TIMESHEET_OVERDUE_TEAM' => ['portal.manager.team-timesheets', 'Open team timesheets'],
        'TIMESHEET_OVERDUE' => ['portal.employee.timesheet', 'Open timesheet'],
        'ATTENDANCE_OVERRIDDEN' => ['portal.employee.timesheet', 'Open timesheet'],
        'EXCESSIVE_LATE_MANAGER' => ['portal.manager.team-timesheets', 'Open team timesheets'],
        'MEETING_SCHEDULED' => ['portal.employee.dashboard', 'Open dashboard'],
        'MEETING_RESCHEDULED' => ['portal.employee.dashboard', 'Open dashboard'],
        'MEETING_CANCELLED' => ['portal.employee.dashboard', 'Open dashboard'],
        'DELEGATION_ASSIGNED' => ['portal.director.delegation', 'Open delegations'],
        'DELEGATION_ACTIVATED' => ['portal.director.delegation', 'Open delegations'],
        'DELEGATION_REVOKED' => ['portal.director.delegation', 'Open delegations'],
        'INTERVIEW_ASSIGNED' => ['portal.recruiter.interviews', 'Open interviews'],
        'INTERVIEW_RESCHEDULED' => ['portal.recruiter.interviews', 'Open interviews'],
        'INTERVIEW_CANCELLED' => ['portal.recruiter.interviews', 'Open interviews'],
        'INTERVIEW_FEEDBACK_SUBMITTED' => ['portal.recruiter.interviews', 'Open interviews'],
        'REQUISITION_PENDING_APPROVAL' => ['portal.recruiter.requisitions', 'Review requisition'],
        'REQUISITION_APPROVED' => ['portal.recruiter.requisitions', 'Open requisitions'],
        'TEAM_MEMBER_ADDED' => ['portal.manager.dashboard', 'Open dashboard'],
        'PROJECT_ASSIGNED' => ['portal.employee.projects', 'Open projects'],
        'PROJECT_REMOVED' => ['portal.employee.projects', 'Open projects'],
        'PROJECT_REQUEST_ACKNOWLEDGED' => ['portal.employee.projects', 'View request'],
        'PROJECT_REQUEST_APPROVED' => ['portal.employee.projects', 'View request'],
        'PROJECT_REQUEST_DECLINED' => ['portal.employee.projects', 'View request'],
        'WELCOME_EMPLOYEE' => ['portal.employee.profile', 'Open my profile'],
        'EMPLOYEE_LEAVING' => ['portal.manager.dashboard', 'Open dashboard'],
        'EMPLOYEE_HANDOVER' => ['portal.manager.dashboard', 'Open dashboard'],
        'CONTRACT_UPLOADED' => ['portal.admin.contracts', 'Open contracts'],
        'CONTRACT_RENEWED' => ['portal.admin.contracts', 'Open contracts'],
        'CONTRACT_ACTIVATED' => ['portal.admin.contracts', 'Open contracts'],
        'CONTRACT_STATUS_CHANGED' => ['portal.admin.contracts', 'Open contracts'],
    ];

    /** Types that only make sense on the admin pages, shown only to people who can open them. */
    private const ADMIN_PAGE_TYPES = [
        'ASSET_REPAIR_REQUESTED' => ['portal.admin.assets', 'Open assets'],
        'ASSET_LOST' => ['portal.admin.assets', 'Open assets'],
        'ASSET_FORMER_EMPLOYEE' => ['portal.admin.assets', 'Recover asset'],
        'ASSET_OVERDUE_L14_DIRECTOR' => ['portal.admin.assets', 'Open assets'],
        'CONTRACT_AUTO_EXPIRED' => ['portal.admin.contracts', 'Open contracts'],
    ];

    protected static function booted(): void
    {
        // Every notification is delivered both in the portal and by email
        static::creating(function (Notification $notification) {
            $notification->channel = 'both';
            $notification->delivered_at = $notification->delivered_at ?? now();
            $notification->expires_at = $notification->expires_at ?? now()->addDays(90);
        });

        static::created(function (Notification $notification) {
            SendNotificationEmail::dispatch($notification->id)->afterCommit();
        });

        static::creating(function (Notification $notification) {
            if (! empty($notification->action_url)) {
                return;
            }

            $type = (string) $notification->type;

            // Expiry alerts for HR, assets held by the user, and a manager's team assets
            $pattern = match (true) {
                (bool) preg_match('/^CONTRACT_EXPIRY_L\d+_HR$/', $type) => ['portal.admin.contracts', 'Open contracts'],
                (bool) preg_match('/^ASSET_OVERDUE_L\d+_MANAGER$/', $type) => ['portal.manager.team-assets', 'Open team assets'],
                (bool) preg_match('/^ASSET_OVERDUE_L\d+$/', $type), $type === 'ASSET_LOANED' => ['portal.employee.assets', 'Open my assets'],
                default => null,
            };

            if ($pattern === null && $type === 'PROJECT_CHANGE_REQUESTED') {
                $role = User::whereKey($notification->user_id)->value('role');
                $pattern = in_array($role, ['admin', 'super_admin'], true)
                    ? ['portal.admin.projects', 'Review request']
                    : ['portal.manager.projects', 'Review request'];
            }

            if ($pattern === null && isset(self::ADMIN_PAGE_TYPES[$type])) {
                // The admin pages are for admins and super admins only
                $role = User::whereKey($notification->user_id)->value('role');
                $pattern = in_array($role, ['admin', 'super_admin'], true) ? self::ADMIN_PAGE_TYPES[$type] : null;
            }

            if ($pattern && Route::has($pattern[0])) {
                $notification->action_url = route($pattern[0], [], false);
                $notification->action_label = $notification->action_label ?: $pattern[1];

                return;
            }

            [$route, $label] = self::DESTINATIONS[$notification->type] ?? [null, null];

            if ($route && Route::has($route)) {
                $notification->action_url = route($route, [], false);
                if ($route === 'portal.employee.leave'
                    && str_starts_with((string) $notification->type, 'LEAVE_')
                    && $notification->reference_id) {
                    $notification->action_url .= '?request_id=' . (int) $notification->reference_id
                        . '#leave-request-' . (int) $notification->reference_id;
                }
                $notification->action_label = $notification->action_label ?: $label;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo('reference', 'reference_type', 'reference_id');
    }

    // Scopes
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function scopeRead($query)
    {
        return $query->where('is_read', true);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    public function scopeUrgent($query)
    {
        return $query->whereIn('priority', ['high', 'urgent']);
    }

    public function scopeCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeNotExpired($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
              ->orWhere('expires_at', '>', now());
        });
    }

    // Helpers
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function markAsRead(): void
    {
        if (!$this->is_read) {
            $this->is_read = true;
            $this->read_at = now();
            $this->save();
        }
    }

    public static function byCategory(User $user, string $category, int $limit = 20)
    {
        return self::where('user_id', $user->id)
            ->category($category)
            ->notExpired()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }
}
