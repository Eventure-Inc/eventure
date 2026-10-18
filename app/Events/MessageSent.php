<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcastNow
{
    use InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    /**
     * Broadcast synchronously rather than via the queue: the task sheet
     * still lists the production queue worker as not-yet-running, and a
     * queued broadcast would silently never fire until that's done.
     */
    public function broadcastOn(): Channel
    {
        return new PrivateChannel("event.{$this->message->event_id}");
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /**
     * @return array{id: int, type: string, body: string, createdAt: string, userId: int|null, userName: string|null}
     */
    public function broadcastWith(): array
    {
        return $this->message->toChatArray();
    }
}
