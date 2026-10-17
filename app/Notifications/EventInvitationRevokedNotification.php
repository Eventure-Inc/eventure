<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventInvitationRevokedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Event $event) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your invitation to {$this->event->name} was withdrawn")
            ->greeting('Your invitation was withdrawn')
            ->line("The host withdrew your invitation to \"{$this->event->name}\". No action is needed.");
    }

    /**
     * The data stored for the notification bell. There's no event link:
     * revoking deletes the invitation, so the person can no longer open
     * the event.
     *
     * @return array{eventId: null, message: string}
     */
    public function toArray(mixed $notifiable): array
    {
        $host = $this->event->host;

        return [
            'eventId' => null,
            'message' => "{$host->first_name} {$host->last_name} withdrew your invitation to \"{$this->event->name}\"",
        ];
    }
}
