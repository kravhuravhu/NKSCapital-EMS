<div class="nks-notif"
     x-data="{ open: false }"
     @click.outside="open = false"
     @keydown.escape.window="open = false"
     wire:poll.60s="refreshCount">

    <button type="button"
            class="nks-icon-btn nks-notif-trigger"
            :class="{ 'is-open': open }"
            @click="open = ! open; if (open) $wire.loadRecent()"
            :aria-expanded="open.toString()"
            aria-haspopup="true"
            aria-controls="nks-notif-panel"
            aria-label="Notifications{{ $unread > 0 ? ' (' . $unread . ' unread)' : '' }}">
        <i class="fa-regular fa-bell" aria-hidden="true"></i>
        @if ($unread > 0)
            <span class="nks-notif-count" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div class="nks-notif-panel"
         id="nks-notif-panel"
         x-show="open"
         x-cloak
         x-transition.origin.top.right
         role="menu"
         aria-label="Unread notifications">

        <div class="nks-notif-head">
            <div class="nks-notif-title">
                <strong>Notifications</strong>
                @if ($unread > 0)
                    <span class="nks-notif-pill">{{ $unread }} unread</span>
                @endif
            </div>

            @if ($unread > 0)
                <button type="button" class="nks-notif-link" wire:click="markAllRead">
                    Mark all read
                </button>
            @endif
        </div>

        <div class="nks-notif-body">
            @forelse ($recent as $item)
                <button type="button"
                        class="nks-notif-item"
                        role="menuitem"
                        wire:key="notif-{{ $item['id'] }}"
                        wire:click="openItem({{ (int) $item['id'] }})">
                    <span class="nks-notif-icon nks-notif-icon--{{ $tone($item['type'] ?? null) }}" aria-hidden="true">
                        <i class="{{ $icon($item['type'] ?? null) }}"></i>
                    </span>

                    <span class="nks-notif-text">
                        <span class="nks-notif-item-title">{{ $item['title'] ?? 'Notification' }}</span>
                        @if (! empty($item['message']))
                            <span class="nks-notif-item-msg">{{ $item['message'] }}</span>
                        @endif
                        <span class="nks-notif-item-time">
                            {{ \Illuminate\Support\Carbon::parse($item['created_at'])->diffForHumans() }}
                        </span>
                    </span>

                    <span class="nks-notif-unread-dot" aria-hidden="true"></span>
                </button>
            @empty
                <div class="nks-notif-empty">
                    <span class="nks-notif-empty-icon" aria-hidden="true">
                        <i class="fa-regular fa-bell-slash"></i>
                    </span>
                    <strong>You have no unread notifications</strong>
                    <small>You're all caught up.</small>
                </div>
            @endforelse
        </div>

        <div class="nks-notif-foot">
            <a href="{{ route('portal.employee.notifications') }}"
               class="nks-notif-viewall"
               wire:navigate
               @click="open = false">
                View all notifications
                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </div>
</div>
