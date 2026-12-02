<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Support\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The signed-in user's own notifications, from all their organizations.
 * Everything here goes through $request->user()->notifications(), so an id
 * that belongs to someone else is simply not found.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(25),
        ]);
    }

    /** Mark it read and go to what it is about. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        // Only ever a path on this site, whatever the stored value says.
        $path = Notifier::safePath($notification->data['url'] ?? null);

        return $path === null ? redirect()->route('notifications.index') : redirect()->to($path);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('All notifications marked as read.'));
    }

    /** A ticked box is on; a box left empty is off. */
    public function updatePreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'preferences' => ['nullable', 'array'],
            'preferences.*' => ['array'],
            'preferences.*.in_app' => ['nullable', 'boolean'],
            'preferences.*.email' => ['nullable', 'boolean'],
            'preferences.*.telegram' => ['nullable', 'boolean'],
        ]);

        $chosen = $data['preferences'] ?? [];

        if (array_diff(array_keys($chosen), Notifier::EVENTS) !== []) {
            throw ValidationException::withMessages(['preferences' => __('That kind of notification does not exist.')]);
        }

        foreach (Notifier::EVENTS as $event) {
            $request->user()->notificationPreferences()->updateOrCreate(['event' => $event], [
                'in_app' => (bool) ($chosen[$event]['in_app'] ?? false),
                'email' => (bool) ($chosen[$event]['email'] ?? false),
                // Only on the form when Telegram is connected; otherwise left as it was.
                ...($request->user()->telegram_chat_id ? ['telegram' => (bool) ($chosen[$event]['telegram'] ?? false)] : []),
            ]);
        }

        return back()->with('status', __('Notification settings saved.'));
    }
}
