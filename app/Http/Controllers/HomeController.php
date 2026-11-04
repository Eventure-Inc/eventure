<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Cards per page for the Past and Canceled events tabs.
     */
    private const EVENTS_PER_PAGE = 10;

    /**
     * Show the home page, with the connections the create-event modal can invite.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Home', [
            'inviteableConnections' => fn () => Connection::query()
                ->involving($user)
                ->where('status', Connection::STATUS_ACCEPTED)
                ->with(['userOne', 'userTwo'])
                ->get()
                ->map(fn (Connection $connection) => $connection->otherUser($user))
                ->sortBy('first_name')
                ->map(fn (User $person) => [
                    'id' => $person->id,
                    'firstName' => $person->first_name,
                    'lastName' => $person->last_name,
                    'displayName' => $person->display_name,
                ])
                ->values(),

            'coverPresets' => Event::coverPresetOptions(),

            'upcomingEvents' => fn () => $this->activeEvents()
                ->where(fn (Builder $query) => $query
                    ->where('host_id', $user->id)
                    ->orWhereHas('invitations', fn (Builder $query) => $query
                        ->where('user_id', $user->id)
                        ->whereIn('status', [EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED])))
                ->with(['host', 'invitations' => fn ($query) => $query->where('user_id', $user->id)])
                ->get()
                ->map(fn (Event $event) => $this->presentEvent($event, $user)),

            'awaitingReply' => fn () => $this->activeEvents()
                ->whereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->where('status', EventInvitation::STATUS_INVITED))
                ->with('host')
                ->get()
                ->map(fn (Event $event) => $this->presentEvent($event, $user)),

            'pastEvents' => Inertia::optional(fn () => $this->pastEvents($user)
                ->with(['host', 'invitations' => fn ($query) => $query->where('user_id', $user->id)])
                ->paginate(self::EVENTS_PER_PAGE, ['*'], 'past_page')
                ->through(fn (Event $event) => $this->presentEvent($event, $user))),

            'cancelledEvents' => Inertia::optional(fn () => $this->cancelledEvents($user)
                ->with(['host', 'invitations' => fn ($query) => $query->where('user_id', $user->id)])
                ->paginate(self::EVENTS_PER_PAGE, ['*'], 'cancelled_page')
                ->through(fn (Event $event) => $this->presentEvent($event, $user))),

            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Events that haven't been cancelled or ended yet, soonest first, with
     * how many people have a confirmed spot.
     *
     * @return Builder<Event>
     */
    private function activeEvents(): Builder
    {
        return Event::query()
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', now())
            ->withCount(['invitations as going_count' => fn (Builder $query) => $query
                ->where('status', EventInvitation::STATUS_GOING)])
            ->orderBy('starts_at');
    }

    /**
     * Events that have ended without being cancelled, most recently ended
     * first, for a host or a confirmed/waitlisted invitee.
     *
     * @return Builder<Event>
     */
    private function pastEvents(User $user): Builder
    {
        return Event::query()
            ->whereNull('cancelled_at')
            ->where('ends_at', '<=', now())
            ->where(fn (Builder $query) => $query
                ->where('host_id', $user->id)
                ->orWhereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->whereIn('status', [EventInvitation::STATUS_GOING, EventInvitation::STATUS_WAITLISTED])))
            ->withCount(['invitations as going_count' => fn (Builder $query) => $query
                ->where('status', EventInvitation::STATUS_GOING)])
            ->orderByDesc('starts_at');
    }

    /**
     * Cancelled events, most recently cancelled first, for a host or
     * anyone who hadn't declined or withdrawn (the same audience the
     * cancellation notification goes to).
     *
     * @return Builder<Event>
     */
    private function cancelledEvents(User $user): Builder
    {
        return Event::query()
            ->whereNotNull('cancelled_at')
            ->where(fn (Builder $query) => $query
                ->where('host_id', $user->id)
                ->orWhereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->whereIn('status', [
                        EventInvitation::STATUS_INVITED,
                        EventInvitation::STATUS_GOING,
                        EventInvitation::STATUS_WAITLISTED,
                    ])))
            ->withCount(['invitations as going_count' => fn (Builder $query) => $query
                ->where('status', EventInvitation::STATUS_GOING)])
            ->orderByDesc('cancelled_at');
    }

    /**
     * The fields an event card needs, with the start time shown in the viewer's timezone.
     *
     * @return array<string, mixed>
     */
    private function presentEvent(Event $event, User $user): array
    {
        $invitation = $event->relationLoaded('invitations') ? $event->invitations->first() : null;

        return [
            'id' => $event->id,
            'name' => $event->name,
            'location' => $event->location,
            'coverUrl' => $event->coverUrl(),
            'startsAt' => $event->starts_at->setTimezone($user->timezone)->format('D, M j · g:i a'),
            'hostName' => $event->host->first_name.' '.substr($event->host->last_name, 0, 1).'.',
            'goingCount' => $event->going_count,
            'capacity' => $event->capacity,
            'role' => match (true) {
                $event->host_id === $user->id => 'hosting',
                $invitation?->isWaitlisted() => 'waitlisted',
                $invitation?->status === EventInvitation::STATUS_INVITED => 'invited',
                default => 'going',
            },
            'waitlistPosition' => $invitation?->position,
            'cancelledAt' => $event->cancelled_at?->setTimezone($user->timezone)->format('M j, Y'),
        ];
    }
}
