<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Something that happened, kept in the person's notification list. Stored at
 * once (not queued) so the bell shows it on the next page. Built by App\Support\Notifications\Notifier.
 */
class ActivityNotification extends Notification
{
    /** @param  array<string, mixed>  $data */
    public function __construct(public array $data) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
