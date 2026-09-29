<?php

namespace App\Notifications;

use App\Models\EmailInvite;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailInviteNotification extends Notification
{
    public function __construct(public readonly EmailInvite $invite) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $inviter = $this->invite->inviter;

        return (new MailMessage)
            ->subject("{$inviter->first_name} invited you to Eventure")
            ->greeting('You\'ve been invited to Eventure')
            ->line("{$inviter->first_name} {$inviter->last_name} wants to connect with you on Eventure, a private event planner for the people you know.")
            ->action('Accept invitation', url('/i/'.$this->invite->token))
            ->line("This invitation expires on {$this->invite->expires_at->toFormattedDateString()}.");
    }
}
