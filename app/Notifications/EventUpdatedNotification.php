<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventUpdatedNotification extends Notification implements ShouldQueue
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
            ->subject("{$this->event->name} has been updated")
            ->greeting('Some details have changed')
            ->line("The host made changes to \"{$this->event->name}\". Take a look to see what's new.")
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
            'message' => "{$host->first_name} {$host->last_name} updated \"{$this->event->name}\"",
        ];
    }
}
