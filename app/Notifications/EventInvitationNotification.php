<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventInvitationNotification extends Notification implements ShouldQueue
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
        $startsAt = $this->event->starts_at->setTimezone($notifiable->timezone);

        return (new MailMessage)
            ->subject("You're invited to {$this->event->name}")
            ->greeting("You're invited to {$this->event->name}")
            ->line("{$this->event->host->first_name} {$this->event->host->last_name} invited you to \"{$this->event->name}\", {$startsAt->isoFormat('ddd, MMM D [at] h:mm A')} at {$this->event->location}.")
            ->action('View event', route('events.show', $this->event));
    }
}
