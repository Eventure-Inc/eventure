<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SendMessage
{
    /**
     * Post a chat message to an event.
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

        return $event->messages()->create([
            'user_id' => $user->id,
            'body' => $validated['body'],
            'type' => Message::TYPE_USER,
        ]);
    }
}
