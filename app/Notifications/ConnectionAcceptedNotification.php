<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

class ConnectionAcceptedNotification extends Notification
{
    public function __construct(public readonly User $acceptedBy) {}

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
     * The data stored for the notification bell, linking to the People
     * page where the new connection now appears.
     *
     * @return array{url: string, message: string}
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            'url' => route('people.index', [], false),
            'message' => "{$this->acceptedBy->first_name} {$this->acceptedBy->last_name} accepted your connection request",
        ];
    }
}
