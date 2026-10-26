<?php

namespace App\Actions\Events;

use App\Models\Connection;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateEvent
{
    /**
     * Create an event hosted by the given user and invite the chosen
     * connections; at least one is required. The event and its
     * invitations are saved together, or not at all.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(User $host, array $input): Event
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['required', 'string', 'max:255'],
            'place_id' => ['nullable', 'string', 'max:255'],
            'formatted_address' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'reminder_offset' => ['required', 'integer', 'min:0'],
            'invitee_ids' => ['required', 'array', 'min:1'],
            'invitee_ids.*' => ['integer', 'distinct'],
        ], [
            'invitee_ids.required' => __('Invite at least one connection.'),
            'invitee_ids.min' => __('Invite at least one connection'),
        ])->validate();

        $inviteeIds = $validated['invitee_ids'];

        if (array_diff($inviteeIds, Connection::acceptedUserIdsFor($host)) !== []) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('You can only invite your connections.'),
            ]);
        }

        $event = DB::transaction(function () use ($host, $validated, $inviteeIds) {
            $event = $host->hostedEvents()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'location' => $validated['location'],
                'place_id' => $validated['place_id'] ?? null,
                'formatted_address' => $validated['formatted_address'] ?? null,
                'starts_at' => CarbonImmutable::parse($validated['starts_at'], $host->timezone)->utc(),
                'ends_at' => CarbonImmutable::parse($validated['ends_at'], $host->timezone)->utc(),
                'capacity' => $validated['capacity'] ?? null,
                'reminder_offset' => $validated['reminder_offset'],
            ]);

            foreach ($inviteeIds as $userId) {
                $event->invitations()->create(['user_id' => $userId]);
            }

            return $event;
        });

        if ($inviteeIds !== []) {
            Notification::send(User::whereIn('id', $inviteeIds)->get(), new EventInvitationNotification($event));
        }

        return $event;
    }
}
