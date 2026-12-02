<?php

namespace App\Notifications;

use App\Support\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email for one thing that happened, sent from the queue in the recipient's language. */
class ActivityEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $data  the same data the in-app notification stores */
    public function __construct(public array $data) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = Notifier::text($this->data);

        return (new MailMessage)
            ->subject($text)
            ->view('emails.notifications.list', ['heading' => $text, 'items' => [$this->data], 'single' => true]);
    }
}
