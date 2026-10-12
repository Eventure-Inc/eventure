<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventCapacityReducedNotification extends Notification implements ShouldQueue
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
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You've been moved to the waitlist for {$this->event->name}")
            ->greeting("You're on the waitlist")
            ->line("The host reduced the capacity for \"{$this->event->name}\", so your confirmed spot was given up. You've been moved to the waitlist and will be notified if a spot opens up.")
            ->action('View event', route('events.show', $this->event));
    }
}
