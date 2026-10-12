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
     * or cancelled), and only while the event hasn't ended or been
     * cancelled.
     */
    public function chat(User $user, Event $event): bool
    {
        if ($event->cancelled_at !== null || ! $event->ends_at->isFuture()) {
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

    /**
     * Whether the user can edit this event: only the host, only while
     * it's not cancelled, and only before it ends.
     */
    public function update(User $user, Event $event): bool
    {
        return $this->manages($user, $event);
    }

    /**
     * Whether the user can cancel this event: only the host, only while
     * it's not already cancelled, and only before it ends.
     */
    public function cancel(User $user, Event $event): bool
    {
        return $this->manages($user, $event);
    }

    /**
     * Whether the user hosts this event and it's still open to changes.
     */
    private function manages(User $user, Event $event): bool
    {
        return $event->host_id === $user->id
            && $event->cancelled_at === null
            && $event->ends_at->isFuture();
    }
}
