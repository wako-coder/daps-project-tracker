<div class="relative" wire:poll.60s x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
    <button type="button" class="button button-quiet inline-flex items-center gap-2"
            x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-expanded="false" aria-controls="notification-menu"
            aria-label="{{ $unread > 0 ? __('Notifications (:count unread)', ['count' => $unread]) : __('Notifications') }}">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
        </svg>
        @if ($unread > 0)
            <span class="badge badge-done" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </button>

    <div id="notification-menu" x-show="open" x-cloak
         class="absolute right-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded border border-line bg-surface p-4 shadow-lg">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="m-0 text-base">{{ __('Notifications') }}</h2>
            @if ($unread > 0)
                <button type="button" class="link-button text-sm" wire:click="markAllRead">{{ __('Mark all as read') }}</button>
            @endif
        </div>

        @if ($notifications->isEmpty())
            <p class="empty">{{ __('No notifications yet.') }}</p>
        @else
            <ul class="m-0 flex list-none flex-col gap-3 p-0">
                @foreach ($notifications as $notification)
                    <li wire:key="notification-{{ $notification->id }}">@include('notifications.partials.item')</li>
                @endforeach
            </ul>
        @endif

        <p class="mb-0 mt-3 border-t border-line pt-3 text-sm"><a href="{{ route('notifications.index') }}">{{ __('See all notifications') }}</a></p>
    </div>
</div>
