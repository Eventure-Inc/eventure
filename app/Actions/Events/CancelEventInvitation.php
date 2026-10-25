<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Support\Facades\DB;

class CancelEventInvitation
{
    public function __construct(private readonly PostSystemMessage $postSystemMessage) {}

    /**
     * Withdraw from an event after having accepted or been waitlisted. If
     * this freed up a confirmed spot, the event chat is told, and the next
     * person in line on the waitlist is promoted, notified, and announced
     * in the chat too; either way, the remaining waitlist positions are
     * closed up so they stay contiguous. Leaving the waitlist isn't posted
     * to the chat, since only the host may see who's waiting.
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
                // Worded to fit both leaving and being removed by the host,
                // since this action handles both.
                $this->postSystemMessage->post($event, "{$invitation->user->chatName()} is no longer going.");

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

        $next->setRelation('event', $event)->load('user');

        $this->postSystemMessage->post($event, "{$next->user->chatName()} is going.");

        return $next;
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
