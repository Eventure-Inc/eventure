<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Support\Facades\DB;

class CancelEventInvitation
{
    /**
     * Withdraw from an event after having accepted or been waitlisted. If
     * this freed up a confirmed spot, the next person in line on the
     * waitlist is promoted and notified; either way, the remaining
     * waitlist positions are closed up so they stay contiguous.
     *
     * Returns whether the invitee was actually withdrawn: false when a
     * repeated request found them already gone.
     */
    public function cancel(EventInvitation $invitation): bool
    {
        [$withdrew, $promoted] = DB::transaction(function () use ($invitation): array {
            $event = Event::whereKey($invitation->event_id)->lockForUpdate()->firstOrFail();

            $invitation->refresh();

            if (! in_array($invitation->status, [EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED], true)) {
                return [false, null];
            }

            $wasGoing = $invitation->isGoing();
            $vacatedPosition = $invitation->position;

            $invitation->forceFill([
                'status' => EventInvitation::STATUS_CANCELLED,
                'position' => null,
                'responded_at' => now(),
            ])->save();

            if ($wasGoing) {
                return [true, $this->promoteNextWaitlisted($event)];
            }

            $this->closeWaitlistGap($event, $vacatedPosition);

            return [true, null];
        });

        // Notify after the transaction commits, so the email never goes
        // out ahead of the promotion it's reporting.
        if ($promoted !== null) {
            $promoted->user->notify(new WaitlistPromotedNotification($promoted->event));
        }

        return $withdrew;
    }

    /**
     * Promote the longest-waiting invitee to a confirmed spot, then close
     * up the gap their waitlist position left behind.
     */
    private function promoteNextWaitlisted(Event $event): ?EventInvitation
    {
        $next = $event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->orderBy('position')
            ->first();

        if ($next === null) {
            return null;
        }

        $vacatedPosition = $next->position;

        $next->forceFill([
            'status' => EventInvitation::STATUS_GOING,
            'position' => null,
        ])->save();

        $this->closeWaitlistGap($event, $vacatedPosition);

        return $next->setRelation('event', $event)->load('user');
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
            ->decrement('position');
    }
}
