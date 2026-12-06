<?php

namespace App\Livewire\Shared;

use App\Livewire\Employee\Notifications;
use App\Support\Api;
use Livewire\Component;
use App\Livewire\Concerns\HasFlashMessages;

class NotificationBadge extends Component
{
    use HasFlashMessages;

    /** How many unread notifications the bell dropdown shows. */
    public const PREVIEW_LIMIT = 5;

    public int $unread = 0;

    /** @var array<int, array<string, mixed>> */
    public array $recent = [];

    public bool $loadingRecent = false;

    public function mount(): void
    {
        $this->refreshCount();
    }

    public function refreshCount(): void
    {
        $response = Api::get('/notifications/unread/count');

        if ($response['ok']) {
            $this->unread = (int) ($response['data']['total'] ?? 0);
        }
    }

    /** Latest unread notifications, newest first. Called when the dropdown opens and on each poll while it is open. */
    public function loadRecent(): void
    {
        $response = Api::get('/notifications/list', [
            'unread_only' => 1,
            'per_page' => self::PREVIEW_LIMIT,
        ]);

        if (! $response['ok']) {
            return;
        }

        $items = $response['data']['notifications']['data'] ?? [];

        $this->recent = array_slice($items, 0, self::PREVIEW_LIMIT);
        $this->unread = (int) ($response['data']['unread_count'] ?? $this->unread);
    }

    /** Mark one read, then follow its link (same-site paths only). */
    public function openItem(int $notificationId): void
    {
        $url = null;

        foreach ($this->recent as $item) {
            if ((int) ($item['id'] ?? 0) === $notificationId) {
                $url = $item['action_url'] ?? null;
            }
        }

        Api::post('/notifications/mark-read', ['notification_id' => $notificationId]);

        $this->recent = array_values(array_filter(
            $this->recent,
            fn ($item) => (int) ($item['id'] ?? 0) !== $notificationId
        ));

        $this->refreshCount();

        if ($url && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $this->redirect($url, navigate: true);
        }
    }

    public function markAllRead(): void
    {
        $response = Api::post('/notifications/mark-all-read');

        if ($response['ok']) {
            $this->recent = [];
            $this->unread = 0;
        }
    }

    public function render()
    {
        return view('livewire.shared.notification-badge', [
            'icon' => fn (?string $type) => Notifications::iconForType($type),
            'tone' => fn (?string $type) => Notifications::toneForType($type),
        ]);
    }
}
