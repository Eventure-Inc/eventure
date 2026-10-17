<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use Illuminate\Notifications\Notification;

class AttendeeLeftNotification extends Notification
{
    public function __construct(
        public readonly Event $event,
        public readonly User $attendee,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * The data stored for the notification bell.
     *
     * @return array{eventId: int, message: string}
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            'eventId' => $this->event->id,
            'message' => "{$this->attendee->first_name} {$this->attendee->last_name} left {$this->event->name}",
        ];
    }
}
