<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use Illuminate\Support\Facades\DB;

class AcceptEventInvitation
{
    /**
     * Accept an event invitation. Gives the invitee a confirmed spot if
     * there's room, otherwise puts them on the waitlist, strictly in the
     * order they accepted.
     */
    public function accept(EventInvitation $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $event = Event::whereKey($invitation->event_id)->lockForUpdate()->firstOrFail();

            $invitation->refresh();

            if ($invitation->status !== EventInvitation::STATUS_INVITED) {
                return;
            }
            $goingCount = $event->invitations()
                ->where('status', EventInvitation::STATUS_GOING)
                ->count();

            $hasRoom = $event->capacity === null || $goingCount < $event->capacity;

            $invitation->forceFill([
                'status' => $hasRoom ? EventInvitation::STATUS_GOING : EventInvitation::STATUS_WAITLISTED,
                'position' => $hasRoom ? null : $this->nextWaitlistPosition($event),
                'responded_at' => now(),
            ])->save();
        });
    }

    /**
     * The next strict-FCFS waitlist position for this event.
     */
    private function nextWaitlistPosition(Event $event): int
    {
        return ($event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->max('position') ?? 0) + 1;
    }
}
