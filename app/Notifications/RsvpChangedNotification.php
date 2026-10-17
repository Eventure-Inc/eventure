<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Notifications\Notification;

class RsvpChangedNotification extends Notification
{
    public function __construct(
        public readonly Event $event,
        public readonly User $attendee,
        public readonly string $status,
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
        $name = "{$this->attendee->first_name} {$this->attendee->last_name}";

        return [
            'eventId' => $this->event->id,
            'message' => match ($this->status) {
                EventInvitation::STATUS_GOING => "{$name} is going to {$this->event->name}",
                EventInvitation::STATUS_WAITLISTED => "{$name} joined the waitlist for {$this->event->name}",
                default => "{$name} declined to join \"{$this->event->name}\"",
            },
        ];
    }
}
