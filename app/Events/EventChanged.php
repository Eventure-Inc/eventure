<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells every browser viewing an event's page that something about the
 * event changed (its details, or who is invited/going/waitlisted), so it
 * can reload. Carries no data on purpose: each viewer sees a different
 * version of the page (their timezone, their own invitation, host-only
 * lists), so each browser re-asks the server for its own.
 */
class EventChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $eventId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("event.{$this->eventId}");
    }

    public function broadcastAs(): string
    {
        return 'event.changed';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
