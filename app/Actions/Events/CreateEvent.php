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
     * connections. The event and its invitations are saved together,
     * or not at all.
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
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'reminder_offset' => ['required', 'integer', 'min:0'],
            'invitee_ids' => ['array'],
            'invitee_ids.*' => ['integer', 'distinct'],
        ])->validate();

        $inviteeIds = $validated['invitee_ids'] ?? [];

        if (array_diff($inviteeIds, $this->connectedUserIds($host)) !== []) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('You can only invite your connections.'),
            ]);
        }

        $event = DB::transaction(function () use ($host, $validated, $inviteeIds) {
            $event = $host->hostedEvents()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'location' => $validated['location'],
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

    /**
     * The ids of everyone the host has an accepted connection with.
     *
     * @return array<int, int>
     */
    private function connectedUserIds(User $host): array
    {
        return Connection::involving($host)
            ->where('status', Connection::STATUS_ACCEPTED)
            ->get()
            ->map(fn (Connection $connection) => $connection->user_1_id === $host->id
                ? $connection->user_2_id
                : $connection->user_1_id)
            ->all();
    }
}
