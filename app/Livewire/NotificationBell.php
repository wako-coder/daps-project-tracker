<?php

namespace App\Livewire;

use Illuminate\View\View;
use Livewire\Component;

/**
 * The bell on every signed-in page. Reads only the signed-in user's own
 * notifications, which are not tenant data, so it works on any page and in
 * Livewire's own update requests (which carry no organization).
 */
class NotificationBell extends Component
{
    public function markAllRead(): void
    {
        auth()->user()?->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.notification-bell', [
            'unread' => $user?->unreadNotifications()->count() ?? 0,
            'notifications' => $user?->notifications()->limit(8)->get() ?? collect(),
        ]);
    }
}
