<?php

namespace App\Actions\Events;

use App\Events\MessageSent;
use App\Models\Event;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SendMessage
{
    /**
     * Post a chat message to an event and broadcast it live to anyone
     * else with the event open.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function send(Event $event, User $user, array $input): Message
    {
        $validated = Validator::make($input, [
            'body' => ['required', 'string', 'max:2000'],
        ])->validate();

        $message = $event->messages()->create([
            'user_id' => $user->id,
            'body' => $validated['body'],
            'type' => Message::TYPE_USER,
        ]);

        // Already have the author in hand — skip the lazy-load toChatArray()
        // would otherwise trigger for the userName field.
        $message->setRelation('user', $user);

        // Broadcast to everyone, including the poster: the frontend's
        // message list is only ever appended to by this channel (not by
        // the post request's own response), so the poster needs their own
        // message delivered the same way as everyone else's.
        broadcast(new MessageSent($message));

        return $message;
    }
}
