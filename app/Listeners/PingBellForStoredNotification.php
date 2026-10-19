<?php

namespace App\Listeners;

use App\Events\BellChanged;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;

class PingBellForStoredNotification
{
    /**
     * After a notification is stored for the bell's Activity section,
     * ping its recipient. Mail-only notifications don't touch the bell.
     */
    public function handle(NotificationSent $event): void
    {
        if ($event->channel === 'database' && $event->notifiable instanceof User) {
            BellChanged::dispatch($event->notifiable->id);
        }
    }
}
