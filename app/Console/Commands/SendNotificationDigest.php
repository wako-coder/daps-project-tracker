<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\DigestEmail;
use App\Support\Notifications\Notifier;
use Illuminate\Console\Command;
use Throwable;

/**
 * The morning email. Run every hour; each run serves the people for whom it is
 * now between 08:00 and 09:00 in their own time zone. One email per person,
 * listing their unread notifications that have not been emailed yet.
 *
 * Reads only users and their notifications, neither of which is tenant data.
 */
class SendNotificationDigest extends Command
{
    /** Items in one email. Anything beyond this waits for the next day's. */
    private const LIMIT = 100;

    protected $signature = 'notifications:digest';

    protected $description = 'Email each user their unread notifications, at 08:00 in their own time zone';

    public function handle(): int
    {
        $timezones = User::query()->distinct()->pluck('timezone')
            ->filter(fn ($timezone) => $this->hourIn($timezone) === 8)
            ->values();

        $sent = 0;

        User::query()
            ->whereIn('timezone', $timezones)
            ->whereHas('notifications', fn ($notifications) => $notifications->whereNull('read_at')->whereNull('digested_at'))
            ->chunkById(200, function ($users) use (&$sent) {
                foreach ($users as $user) {
                    $sent += (int) $this->sendTo($user);
                }
            });

        $this->info("Sent {$sent} digests.");

        return self::SUCCESS;
    }

    private function sendTo(User $user): bool
    {
        $emailOff = $user->notificationPreferences()->where('email', false)->pluck('event')->all();

        $notifications = $user->unreadNotifications()
            ->whereNull('digested_at')
            ->whereNotIn('data->event', $emailOff)
            ->reorder('created_at')
            ->limit(self::LIMIT)
            ->get();

        if ($notifications->isEmpty()) {
            return false;
        }

        $user->notify((new DigestEmail($notifications->pluck('data')->values()->all()))->locale(Notifier::localeFor($user)));

        $user->notifications()->whereKey($notifications->modelKeys())->update(['digested_at' => now()]);

        return true;
    }

    private function hourIn(?string $timezone): ?int
    {
        try {
            return now($timezone ?: config('app.timezone'))->hour;
        } catch (Throwable) {
            return null;
        }
    }
}
