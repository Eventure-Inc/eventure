<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountLockedNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject('Your Eventure account has been locked')
            ->greeting('Your account has been locked')
            ->line('An Eventure administrator has locked your account, so you won\'t be able to sign in until it\'s unlocked.')
            ->line('Your events and connections haven\'t been changed.')
            ->line('If you think this is a mistake, please contact an Eventure administrator.');
    }
}
