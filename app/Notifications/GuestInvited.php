<?php

namespace App\Notifications;

use App\Support\Projects\GuestAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emailed to someone invited to follow a project as a guest. */
class GuestInvited extends Notification
{
    use Queueable;

    public function __construct(public string $project, public string $organization, public string $inviter, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':inviter shared :project with you', ['inviter' => $this->inviter, 'project' => $this->project]))
            ->line(__(':inviter of :organization invited you to follow the project :project: its tasks, milestones and files.', ['inviter' => $this->inviter, 'organization' => $this->organization, 'project' => $this->project]))
            ->action(__('Open the project'), $this->url)
            ->line(__('The link works for :days days. Sign in or create an account with this email address to accept.', ['days' => GuestAccess::INVITATION_DAYS]));
    }
}
