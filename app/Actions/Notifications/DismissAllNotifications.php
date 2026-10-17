<?php

namespace App\Actions\Notifications;

use App\Models\Connection;
use App\Models\Event;
use App\Models\NotificationDismissal;
use App\Models\User;

class DismissAllNotifications
{
    /**
     * Dismiss every notification-worthy thing currently shown in the
     * bell for this user — pending connection requests, unanswered
     * event invitations, and unread event chats — without resolving
     * any of them. Each stays pending/unanswered/unread-but-visible
     * exactly as a single dismiss already leaves it.
     */
    public function dismiss(User $user): void
    {
        Connection::pendingRequestsFor($user)->get()->each(
            fn (Connection $connection) => NotificationDismissal::dismiss(
                $user,
                NotificationDismissal::TYPE_CONNECTION_REQUEST,
                $connection->id,
            ),
        );

        Event::awaitingReplyFor($user)->get()->each(
            fn (Event $event) => NotificationDismissal::dismiss(
                $user,
                NotificationDismissal::TYPE_EVENT_INVITATION,
                $event->id,
            ),
        );

        collect(Event::unreadChatsFor($user))->each(
            fn (Event $event) => NotificationDismissal::dismiss(
                $user,
                NotificationDismissal::TYPE_EVENT_CHAT,
                $event->id,
            ),
        );

        $user->unreadNotifications()->update(['read_at' => now()]);
    }
}
