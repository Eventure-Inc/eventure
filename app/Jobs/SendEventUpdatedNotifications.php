<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\EventUpdatedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class SendEventUpdatedNotifications implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     *
     * @param  CarbonImmutable  $detailsUpdatedAt  The event's `details_updated_at` at the moment this job was
     *                                             dispatched, so a later edit's own (later) job is the one that
     *                                             actually sends — this one no-ops if it's gone stale.
     */
    public function __construct(
        public readonly int $eventId,
        public readonly CarbonImmutable $detailsUpdatedAt,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $event = Event::find($this->eventId);

        if ($event === null || $event->cancelled_at !== null) {
            return;
        }

        if ($event->details_updated_at === null || ! $event->details_updated_at->eq($this->detailsUpdatedAt)) {
            return;
        }

        $recipients = $event->invitees()
            ->wherePivotIn('status', [EventInvitation::STATUS_INVITED, EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED])
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new EventUpdatedNotification($event));
        }
    }
}
