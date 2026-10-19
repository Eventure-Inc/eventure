<?php

namespace App\Actions\Events;

use App\Events\MessageSent;
use App\Models\Event;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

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

        // Broadcast is best-effort: the message is already saved, and the
        // event page falls back to polling when the live connection is
        // down, so a stopped Reverb server shouldn't fail the post.
        try {
            event(new MessageSent($message));
        } catch (Throwable $exception) {
            report($exception);
        }

        return $message;
    }
}
