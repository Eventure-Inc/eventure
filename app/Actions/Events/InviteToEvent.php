<?php

namespace App\Actions\Events;

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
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
     * Anyone whose invitation was cancelled (removed by the host, or left on their own)
     * can be invited again; anyone still on the roster or who declined is rejected.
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

        $existing = $event->invitations()->whereIn('user_id', $inviteeIds)->get()->keyBy('user_id');

        if ($existing->contains(fn (EventInvitation $invitation) => $invitation->status !== EventInvitation::STATUS_CANCELLED)) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('Some of these people already have an invitation to this event.'),
            ]);
        }

        DB::transaction(function () use ($event, $inviteeIds, $existing) {
            foreach ($inviteeIds as $userId) {
                $previous = $existing->get($userId);

                if ($previous === null) {
                    $event->invitations()->create(['user_id' => $userId]);

                    continue;
                }

                $previous->forceFill([
                    'status' => EventInvitation::STATUS_INVITED,
                    'position' => null,
                    'invited_at' => now(),
                    'responded_at' => null,
                ])->save();
            }
        });

        Notification::send(User::whereIn('id', $inviteeIds)->get(), new EventInvitationNotification($event));
    }
}
