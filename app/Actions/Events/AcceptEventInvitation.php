<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\RsvpChangedNotification;
use Illuminate\Support\Facades\DB;

class AcceptEventInvitation
{
    public function __construct(private readonly PostSystemMessage $postSystemMessage) {}

    /**
     * Accept an event invitation. Gives the invitee a confirmed spot if
     * there's room, otherwise puts them on the waitlist, strictly in the
     * order they accepted, then lets the host know. A confirmed spot is
     * also announced in the event chat; a waitlist spot isn't, since only
     * the host may see who's waiting.
     *
     * Returns the invitee's new status, or null when a repeated request
     * found the invitation already answered.
     */
    public function accept(EventInvitation $invitation): ?string
    {
        $status = DB::transaction(function () use ($invitation): ?string {
            $event = Event::whereKey($invitation->event_id)->lockForUpdate()->firstOrFail();

            $invitation->refresh();

            if ($invitation->status !== EventInvitation::STATUS_INVITED) {
                return null;
            }

            $goingCount = $event->invitations()
                ->where('status', EventInvitation::STATUS_GOING)
                ->count();

            $hasRoom = $event->capacity === null || $goingCount < $event->capacity;
            $status = $hasRoom ? EventInvitation::STATUS_GOING : EventInvitation::STATUS_WAITLISTED;

            $invitation->forceFill([
                'status' => $status,
                'position' => $hasRoom ? null : $this->nextWaitlistPosition($event),
                'responded_at' => now(),
            ])->save();

            if ($hasRoom) {
                $this->postSystemMessage->post($event, "{$invitation->user->chatName()} is going.");
            }

            return $status;
        });

        if ($status !== null) {
            $invitation->event->host->notify(new RsvpChangedNotification($invitation->event, $invitation->user, $status));
        }

        return $status;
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
