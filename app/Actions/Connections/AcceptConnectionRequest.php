<?php

namespace App\Actions\Connections;

use App\Models\Connection;
use App\Models\User;
use App\Notifications\ConnectionAcceptedNotification;

class AcceptConnectionRequest
{
    /**
     * Accept a pending connection request, then let the person who sent
     * it know.
     *
     * Returns whether it was actually accepted: false when a repeated
     * request found it already answered.
     */
    public function accept(Connection $connection): bool
    {
        $accepted = Connection::query()
            ->whereKey($connection->id)
            ->where('status', Connection::STATUS_PENDING)
            ->update([
                'status' => Connection::STATUS_ACCEPTED,
                'responded_at' => now(),
            ]) === 1;

        if (! $accepted) {
            return false;
        }

        $connection->refresh();

        $connection->requester->notify(
            new ConnectionAcceptedNotification(User::findOrFail($connection->recipientId())),
        );

        return true;
    }
}
