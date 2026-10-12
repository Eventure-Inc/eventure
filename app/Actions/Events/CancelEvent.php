<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\EventCancelledNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CancelEvent
{
    /**
     * Cancel an event and notify everyone with a live relationship to it
     * (invited, going, or waitlisted) that it's off.
     */
    public function cancel(Event $event): void
    {
        $cancelled = DB::transaction(function () use ($event): bool {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($event->cancelled_at !== null) {
                return false;
            }

            $event->forceFill(['cancelled_at' => now()])->save();

            return true;
        });

        if (! $cancelled) {
            return;
        }

        $recipients = $event->invitees()
            ->wherePivotIn('status', [
                EventInvitation::STATUS_INVITED,
                EventInvitation::STATUS_GOING,
                EventInvitation::STATUS_WAITLISTED,
            ])
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new EventCancelledNotification($event));
        }
    }
}
