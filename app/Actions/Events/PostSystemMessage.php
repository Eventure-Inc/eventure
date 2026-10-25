<?php

namespace App\Actions\Events;

use App\Events\MessageSent;
use App\Models\Event;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Throwable;

class PostSystemMessage
{
    /**
     * Post an automatic message to an event's chat, such as "Grace L. is
     * going." Call it inside the transaction that made the change it
     * reports, so the two are saved together or not at all; the live
     * broadcast waits until that transaction commits.
     *
     * Only post what every chat member may see: chat is open to all
     * invitees, but who's waitlisted or declined is for the host alone.
     */
    public function post(Event $event, string $body): Message
    {
        $message = $event->messages()->create([
            'user_id' => null,
            'body' => $body,
            'type' => Message::TYPE_SYSTEM,
        ]);

        // Best-effort, like SendMessage: the message is already saved and
        // the event page falls back to polling when Reverb is down.
        DB::afterCommit(function () use ($message): void {
            try {
                event(new MessageSent($message));
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return $message;
    }
}
