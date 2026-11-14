<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The first name is passed in rather than read from a User model,
     * because the account is deleted before this queued email is sent.
     */
    public function __construct(public readonly string $firstName) {}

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
        return (new MailMessage)
            ->subject('Your Eventure account has been deleted')
            ->greeting("Hi {$this->firstName},")
            ->line('An Eventure administrator has deleted your account.')
            ->line('Your profile, connections, and the events you were hosting have been removed, and you can no longer sign in.')
            ->line('If you think this is a mistake, please contact an Eventure administrator.');
    }
}
