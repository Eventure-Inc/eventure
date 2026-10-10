<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;

class EventPolicy
{
    /**
     * Whether the user can view this event: the host, or anyone who was
     * ever invited (a one-time grant - declining or leaving doesn't take
     * away the ability to see the event or read its chat history).
     */
    public function view(User $user, Event $event): bool
    {
        return $event->host_id === $user->id
            || $event->invitations()->where('user_id', $user->id)->exists();
    }

    /**
     * Whether the user can post in this event's chat: the host, or an
     * invitee with a still-active relationship to the event (not declined
     * or cancelled), and only while the event hasn't ended yet.
     */
    public function chat(User $user, Event $event): bool
    {
        if (! $event->ends_at->isFuture()) {
            return false;
        }

        if ($event->host_id === $user->id) {
            return true;
        }

        return $event->invitations()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                EventInvitation::STATUS_INVITED,
                EventInvitation::STATUS_GOING,
                EventInvitation::STATUS_WAITLISTED,
            ])
            ->exists();
    }
}
