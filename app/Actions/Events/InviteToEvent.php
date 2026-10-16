<?php

namespace App\Actions\Events;

use App\Models\Connection;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InviteToEvent
{
    /**
     * Invite more of the host's connections to an already-created event.
     * Rejects anyone already on the roster in any status — re-inviting
     * someone who declined or was removed isn't supported here.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function invite(User $host, Event $event, array $input): void
    {
        $validated = Validator::make($input, [
            'invitee_ids' => ['required', 'array', 'min:1'],
            'invitee_ids.*' => ['integer', 'distinct'],
        ])->validate();

        $inviteeIds = $validated['invitee_ids'];

        if (array_diff($inviteeIds, Connection::acceptedUserIdsFor($host)) !== []) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('You can only invite your connections.'),
            ]);
        }

        if ($event->invitations()->whereIn('user_id', $inviteeIds)->exists()) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('Some of these people already have an invitation to this event.'),
            ]);
        }

        DB::transaction(function () use ($event, $inviteeIds) {
            foreach ($inviteeIds as $userId) {
                $event->invitations()->create(['user_id' => $userId]);
            }
        });

        Notification::send(User::whereIn('id', $inviteeIds)->get(), new EventInvitationNotification($event));
    }
}
