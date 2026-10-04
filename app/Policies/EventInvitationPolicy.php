<?php

namespace App\Policies;

use App\Models\EventInvitation;
use App\Models\User;

class EventInvitationPolicy
{
    /**
     * Whether the user can accept or decline this invitation. Only the
     * invitee may respond, only while it's still unanswered, and only
     * before the event ends.
     */
    public function respond(User $user, EventInvitation $invitation): bool
    {
        return $invitation->user_id === $user->id
            && $invitation->status === EventInvitation::STATUS_INVITED
            && $invitation->event->cancelled_at === null
            && $invitation->event->ends_at->isFuture();
    }

    /**
     * Whether the user can withdraw from this event. Only the invitee may
     * withdraw, only while they have a confirmed or waitlisted spot, and
     * only before the event ends.
     */
    public function withdraw(User $user, EventInvitation $invitation): bool
    {
        return $invitation->user_id === $user->id
            && in_array($invitation->status, [EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED], true)
            && $invitation->event->cancelled_at === null
            && $invitation->event->ends_at->isFuture();
    }
}
