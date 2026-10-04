<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /**
     * Show the calendar page. Events are fetched client-side as the visible
     * range changes, so no event data is passed as a prop here.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Calendar', [
            'feedUrl' => URL::to('/calendar/feed/'.$user->calendar_feed_token.'.ics'),
        ]);
    }

    /**
     * The events the user is hosting or invited to (unanswered invites
     * included, dimmed by the frontend) that overlap the given range.
     */
    public function events(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = Validator::make($request->query(), [
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
        ])->validate();

        $start = $validated['start'];
        $end = $validated['end'];

        $events = Event::query()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->where(fn (Builder $query) => $query
                ->where('host_id', $user->id)
                ->orWhereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->whereIn('status', [
                        EventInvitation::STATUS_GOING,
                        EventInvitation::STATUS_WAITLISTED,
                        EventInvitation::STATUS_INVITED,
                    ])))
            ->with(['host', 'invitations' => fn ($query) => $query->where('user_id', $user->id)])
            ->withCount(['invitations as going_count' => fn (Builder $query) => $query
                ->where('status', EventInvitation::STATUS_GOING)])
            ->get()
            ->map(fn (Event $event) => $this->presentEvent($event, $user));

        return response()->json($events);
    }

    /**
     * Shape an event for FullCalendar, with times in the viewer's timezone.
     *
     * @return array<string, mixed>
     */
    private function presentEvent(Event $event, User $user): array
    {
        $invitation = $event->invitations->first();

        $role = match (true) {
            $event->host_id === $user->id => 'hosting',
            $invitation?->isWaitlisted() => 'waitlisted',
            $invitation?->isGoing() => 'going',
            default => 'invited',
        };

        return [
            'id' => (string) $event->id,
            'title' => $event->name,
            'start' => $event->starts_at->setTimezone($user->timezone)->toIso8601String(),
            'end' => $event->ends_at->setTimezone($user->timezone)->toIso8601String(),
            'className' => "fc-role-{$role}",
            'extendedProps' => [
                'eventId' => $event->id,
                'location' => $event->location,
                'hostName' => $event->host->first_name.' '.substr($event->host->last_name, 0, 1).'.',
                'role' => $role,
                'waitlistPosition' => $invitation?->position,
                'goingCount' => $event->going_count,
                'capacity' => $event->capacity,
            ],
        ];
    }
}
