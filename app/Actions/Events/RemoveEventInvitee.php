<?php

namespace App\Actions\Events;

use App\Models\EventInvitation;
use App\Notifications\EventInvitationRemovedNotification;
use App\Notifications\EventInvitationRevokedNotification;
use Illuminate\Support\Facades\DB;

class RemoveEventInvitee
{
    public function __construct(private readonly CancelEventInvitation $cancelAction) {}

    /**
     * Take someone off an event's invitation list, however far they'd
     * gotten: an unanswered invitation is withdrawn outright; a confirmed
     * or waitlisted spot is given up the same way a self-withdrawal is,
     * reusing its promotion and gap-closing. Already declined or
     * cancelled invitations are left alone.
     */
    public function remove(EventInvitation $invitation): void
    {
        match ($invitation->status) {
            EventInvitation::STATUS_INVITED => $this->revoke($invitation),
            EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED => $this->removeConfirmed($invitation),
            default => null,
        };
    }

    /**
     * Withdraw an invitation nobody has answered yet.
     */
    private function revoke(EventInvitation $invitation): void
    {
        $revoked = DB::transaction(function () use ($invitation): ?EventInvitation {
            $invitation->refresh();

            if ($invitation->status !== EventInvitation::STATUS_INVITED) {
                return null;
            }

            $invitation->load(['event', 'user']);
            $invitation->delete();

            return $invitation;
        });

        if ($revoked !== null) {
            $revoked->user->notify(new EventInvitationRevokedNotification($revoked->event));
        }
    }

    /**
     * Give up a confirmed or waitlisted spot on the host's behalf, and
     * notify the person it happened to (a self-withdrawal doesn't, since
     * they already know). Nobody is notified when a repeated request, or
     * the invitee leaving first, means there was nothing left to remove.
     */
    private function removeConfirmed(EventInvitation $invitation): void
    {
        $event = $invitation->event;
        $user = $invitation->user;

        if (! $this->cancelAction->cancel($invitation)) {
            return;
        }

        $user->notify(new EventInvitationRemovedNotification($event));
    }
}
