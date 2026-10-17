<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\NotificationDismissal;
use App\Models\User;

class MarkEventChatRead
{
    /**
     * Record that the user has read this event's chat up to now, clearing
     * its unread-chat notification (dismissing one is the same as marking
     * it read — there's no separate concept for chat).
     */
    public function markRead(Event $event, User $user): void
    {
        NotificationDismissal::dismiss($user, NotificationDismissal::TYPE_EVENT_CHAT, $event->id);
    }
}
