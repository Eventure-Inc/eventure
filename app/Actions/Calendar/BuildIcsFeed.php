<?php

namespace App\Actions\Calendar;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Spatie\IcalendarGenerator\Components\Calendar;
use Spatie\IcalendarGenerator\Components\Event as CalendarEvent;

class BuildIcsFeed
{
    /**
     * Build an iCalendar feed of the events a user is hosting, going to, or
     * waitlisted for. Unanswered invitations are left out - syncing a
     * pending invite into someone's personal calendar before they've
     * accepted it would be misleading.
     */
    public function build(User $user): string
    {
        $events = Event::query()
            ->whereNull('cancelled_at')
            ->where(fn (Builder $query) => $query
                ->where('host_id', $user->id)
                ->orWhereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->whereIn('status', [
                        EventInvitation::STATUS_GOING,
                        EventInvitation::STATUS_WAITLISTED,
                    ])))
            ->get();

        $calendar = Calendar::create('Eventure');

        foreach ($events as $event) {
            $calendar->event(
                CalendarEvent::create($event->name)
                    ->uniqueIdentifier("event-{$event->id}@eventure")
                    ->startsAt($event->starts_at)
                    ->endsAt($event->ends_at)
                    ->address($event->location)
                    ->description($event->description ?? '')
            );
        }

        return $calendar->get();
    }
}
