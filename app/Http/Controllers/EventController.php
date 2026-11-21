<?php

namespace App\Http\Controllers;

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\MarkEventChatRead;
use App\Actions\Events\UpdateEvent;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    /**
     * Create an event and invite the chosen connections.
     */
    public function store(Request $request, CreateEvent $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $event = $action->create($user, $request->only([
            'name',
            'description',
            'location',
            'location_type',
            'place_id',
            'formatted_address',
            'latitude',
            'longitude',
            'starts_at',
            'ends_at',
            'capacity',
            'reminder_offset',
            'invitee_ids',
            'cover_image',
            'cover_preset',
            'ai_cover',
            'ai_background',
            'theme',
        ]));

        return to_route('events.show', $event)->with('status', 'Event created and invitations sent.');
    }

    /**
     * Update an event's details.
     */
    public function update(Request $request, Event $event, UpdateEvent $action): RedirectResponse
    {
        Gate::authorize('update', $event);

        $action->update($event, $request->only([
            'name',
            'description',
            'location',
            'location_type',
            'place_id',
            'formatted_address',
            'latitude',
            'longitude',
            'starts_at',
            'ends_at',
            'capacity',
            'reminder_offset',
            'cover_image',
            'cover_preset',
        ]));

        return back()->with('status', 'Event updated.');
    }

    /**
     * Cancel an event.
     */
    public function cancel(Event $event, CancelEvent $action): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $action->cancel($event);

        return back()->with('status', 'Event cancelled.');
    }

    /**
     * Dismiss an event's unread-chat notification without visiting it.
     */
    public function markChatRead(Request $request, Event $event, MarkEventChatRead $action): RedirectResponse
    {
        Gate::authorize('view', $event);

        /** @var User $user */
        $user = $request->user();

        $action->markRead($event, $user);

        return back()->with('status', 'Notification dismissed.');
    }

    /**
     * Show an event: its details, the viewer's own RSVP, a sample of who's
     * going, and its chat history.
     */
    public function show(Request $request, Event $event, MarkEventChatRead $markChatRead): Response
    {
        Gate::authorize('view', $event);

        /** @var User $user */
        $user = $request->user();

        $markChatRead->markRead($event, $user);

        $event->load(['host', 'invitations' => fn ($query) => $query->where('user_id', $user->id)]);
        $event->loadCount(['invitations as going_count' => fn (Builder $query) => $query
            ->where('status', EventInvitation::STATUS_GOING)]);

        $invitation = $event->invitations->first();

        $attendees = $event->invitations()
            ->where('status', EventInvitation::STATUS_GOING)
            ->with('user')
            ->orderBy('responded_at')
            ->limit(6)
            ->get();

        $messages = $event->messages()
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->reverse()
            ->values();

        $presentAttendee = fn (EventInvitation $invitation) => [
            'id' => $invitation->user->id,
            'firstName' => $invitation->user->first_name,
            'lastName' => $invitation->user->last_name,
        ];

        return Inertia::render('events/Show', [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'description' => $event->description,
                'location' => $event->location,
                'locationType' => $event->location_type,
                'placeId' => $event->place_id,
                'formattedAddress' => $event->formatted_address,
                'latitude' => $event->latitude === null ? null : (float) $event->latitude,
                'longitude' => $event->longitude === null ? null : (float) $event->longitude,
                'coverUrl' => $event->coverUrl(),
                'coverPreset' => $event->cover_preset,
                'backgroundUrl' => $event->backgroundUrl(),
                'startsAt' => $event->starts_at->setTimezone($user->timezone)->toIso8601String(),
                'endsAt' => $event->ends_at->setTimezone($user->timezone)->toIso8601String(),
                'capacity' => $event->capacity,
                'reminderOffset' => $event->reminder_offset,
                'goingCount' => $event->going_count,
                'cancelledAt' => $event->cancelled_at?->toIso8601String(),
                'isHost' => $event->host_id === $user->id,
                'hostId' => $event->host_id,
                'hostName' => "{$event->host->first_name} {$event->host->last_name}",
                'canChat' => Gate::allows('chat', $event),
                'canManage' => Gate::allows('update', $event),
            ],
            'coverPresets' => Event::coverPresetOptions(),
            'invitation' => $invitation ? [
                'status' => $invitation->status,
                'position' => $invitation->position,
                'respondedAt' => $invitation->responded_at?->toIso8601String(),
                'canRespond' => Gate::allows('respond', $invitation),
                'canWithdraw' => Gate::allows('withdraw', $invitation),
            ] : null,
            'attendees' => $attendees->map($presentAttendee),
            'everyoneGoing' => Inertia::optional(fn () => $event->invitations()
                ->where('status', EventInvitation::STATUS_GOING)
                ->with('user')
                ->orderBy('responded_at')
                ->get()
                ->map($presentAttendee)),
            'messages' => $messages->map(fn (Message $message) => $message->toChatArray()),

            'invitees' => Inertia::optional(fn () => $event->host_id !== $user->id ? [] : $event->invitations()
                ->with('user')
                ->get()
                ->map(fn (EventInvitation $invitation) => [
                    'userId' => $invitation->user_id,
                    'firstName' => $invitation->user->first_name,
                    'lastName' => $invitation->user->last_name,
                    'status' => $invitation->status,
                    'position' => $invitation->position,
                ])),

            'inviteableConnections' => Inertia::optional(fn () => $event->host_id !== $user->id
                ? []
                : $this->stillInviteableConnections($event, $user)),
        ]);
    }

    /**
     * The host's accepted connections who don't already have an
     * invitation to this event, for the "invite more" picker.
     *
     * @return Collection<int, array{id: int, firstName: string, lastName: string, displayName: string|null}>
     */
    private function stillInviteableConnections(Event $event, User $user): Collection
    {
        $alreadyInvolvedIds = $event->invitations()
            ->where('status', '!=', EventInvitation::STATUS_CANCELLED)
            ->pluck('user_id')
            ->all();
        $inviteableIds = array_diff(Connection::acceptedUserIdsFor($user), $alreadyInvolvedIds);

        return User::whereIn('id', $inviteableIds)->get()->sortBy('first_name')
            ->map(fn (User $person) => [
                'id' => $person->id,
                'firstName' => $person->first_name,
                'lastName' => $person->last_name,
                'displayName' => $person->display_name,
            ])->values();
    }
}
