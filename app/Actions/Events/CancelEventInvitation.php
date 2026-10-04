<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use Illuminate\Support\Facades\DB;

class CancelEventInvitation
{
    /**
     * Withdraw from an event after having accepted or been waitlisted. If
     * this freed up a confirmed spot, the next person in line on the
     * waitlist is promoted; either way, the remaining waitlist positions
     * are closed up so they stay contiguous.
     */
    public function cancel(EventInvitation $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $event = $invitation->event;
            $wasGoing = $invitation->isGoing();
            $vacatedPosition = $invitation->position;

            $invitation->forceFill([
                'status' => EventInvitation::STATUS_CANCELLED,
                'position' => null,
                'responded_at' => now(),
            ])->save();

            if ($wasGoing) {
                $this->promoteNextWaitlisted($event);
            } else {
                $this->closeWaitlistGap($event, $vacatedPosition);
            }
        });
    }

    /**
     * Promote the longest-waiting invitee to a confirmed spot, then close
     * up the gap their waitlist position left behind.
     */
    private function promoteNextWaitlisted(Event $event): void
    {
        $next = $event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->orderBy('position')
            ->lockForUpdate()
            ->first();

        if ($next === null) {
            return;
        }

        $vacatedPosition = $next->position;

        $next->forceFill([
            'status' => EventInvitation::STATUS_GOING,
            'position' => null,
        ])->save();

        $this->closeWaitlistGap($event, $vacatedPosition);
    }

    /**
     * Shift everyone waitlisted behind the vacated position up by one, so
     * positions stay a contiguous 1, 2, 3…
     */
    private function closeWaitlistGap(Event $event, ?int $vacatedPosition): void
    {
        if ($vacatedPosition === null) {
            return;
        }

        $event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->where('position', '>', $vacatedPosition)
            ->lockForUpdate()
            ->decrement('position');
    }
}
