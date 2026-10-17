<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\RsvpChangedNotification;
use Illuminate\Support\Facades\DB;

class DeclineEventInvitation
{
    /**
     * Decline an event invitation, then let the host know.
     *
     * Returns whether the invitation was actually declined: false when a
     * repeated request found it already answered.
     */
    public function decline(EventInvitation $invitation): bool
    {
        $declined = DB::transaction(function () use ($invitation): bool {
            Event::whereKey($invitation->event_id)->lockForUpdate()->firstOrFail();

            $invitation->refresh();

            if ($invitation->status !== EventInvitation::STATUS_INVITED) {
                return false;
            }

            $invitation->forceFill([
                'status' => EventInvitation::STATUS_DECLINED,
                'responded_at' => now(),
            ])->save();

            return true;
        });

        if ($declined) {
            $invitation->event->host->notify(
                new RsvpChangedNotification($invitation->event, $invitation->user, EventInvitation::STATUS_DECLINED),
            );
        }

        return $declined;
    }
}
