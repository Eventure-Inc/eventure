<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventInvitationRemovedNotification extends Notification implements ShouldQueue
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
            ->subject("You've been removed from {$this->event->name}")
            ->greeting('Removed from an event')
            ->line("The host removed you from \"{$this->event->name}\".")
            ->action('View event', route('events.show', $this->event));
    }

    /**
     * The data stored for the notification bell.
     *
     * @return array{eventId: int, message: string}
     */
    public function toArray(mixed $notifiable): array
    {
        $host = $this->event->host;

        return [
            'eventId' => $this->event->id,
            'message' => "{$host->first_name} {$host->last_name} removed you from \"{$this->event->name}\"",
        ];
    }
}
