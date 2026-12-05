<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\User;

class NotificationService
{
    /**
     * Send a notification to a user (respecting preferences).
     */
    public function send(
        User $user,
        string $type,
        string $title,
        string $message,
        string $category = 'general',
        string $priority = 'normal',
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?int $referenceId = null,
        ?string $referenceType = null,
        ?string $groupKey = null,
        bool $force = false
    ): ?Notification {
        // Every notification is stored for the portal AND emailed. The email is
        // sent by Notification::created -> SendNotificationEmail, so callers that
        // use Notification::create() directly get exactly the same behaviour.
        // Preferences only decide whether a category is highlighted in the portal;
        // they can no longer silence the email.
        NotificationPreference::resolveFor($user, $category);

        return Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'channel' => 'both',
            'category' => $category,
            'priority' => $priority,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
            'reference_id' => $referenceId,
            'reference_type' => $referenceType,
            'group_key' => $groupKey,
            'is_read' => false,
            'delivered_at' => now(),
            'expires_at' => now()->addDays(90),
        ]);
    }

    /**
     * Send a bulk notification to many users.
     */
    public function broadcast(
        array $userIds,
        string $type,
        string $title,
        string $message,
        string $category = 'general',
        string $priority = 'normal',
        ?string $actionUrl = null,
        ?int $referenceId = null,
        ?string $referenceType = null
    ): int {
        $sent = 0;
        foreach ($userIds as $userId) {
            $user = User::find($userId);
            if (!$user || !$user->is_active) continue;
            if ($this->send($user, $type, $title, $message, $category, $priority, $actionUrl, null, $referenceId, $referenceType)) {
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Mark notification as read.
     */
    public function markRead(Notification $notification, User $user): Notification
    {
        if ($notification->user_id !== $user->id) {
            throw new \RuntimeException('Cannot mark another user\'s notification as read.');
        }
        $notification->markAsRead();
        return $notification->fresh();
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllRead(User $user): int
    {
        return Notification::where('user_id', $user->id)
            ->unread()
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Delete a notification.
     */
    public function delete(Notification $notification, User $user): bool
    {
        if ($notification->user_id !== $user->id) {
            throw new \RuntimeException('Cannot delete another user\'s notification.');
        }
        return (bool) $notification->delete();
    }
}
