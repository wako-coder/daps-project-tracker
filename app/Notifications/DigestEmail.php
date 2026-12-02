<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The daily email listing a person's unread notifications. See the notifications:digest command. */
class DigestEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<array<string, mixed>>  $items  the stored data of each notification listed */
    public function __construct(public array $items) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $heading = __('Your unread notifications (:count)', ['count' => count($this->items)]);

        return (new MailMessage)
            ->subject($heading)
            ->view('emails.notifications.list', ['heading' => $heading, 'items' => $this->items, 'single' => false]);
    }
}
