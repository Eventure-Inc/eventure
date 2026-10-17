<?php

namespace App\Actions\Events;

use App\Models\EventInvitation;
use App\Notifications\AttendeeLeftNotification;

class LeaveEvent
{
    public function __construct(private readonly CancelEventInvitation $cancelAction) {}

    /**
     * Withdraw from an event on the invitee's own behalf, then let the
     * host know they're no longer coming. A host removing someone goes
     * through RemoveEventInvitee instead, so the host isn't told about
     * their own action.
     */
    public function leave(EventInvitation $invitation): void
    {
        if (! $this->cancelAction->cancel($invitation)) {
            return;
        }

        $invitation->event->host->notify(new AttendeeLeftNotification($invitation->event, $invitation->user));
    }
}
