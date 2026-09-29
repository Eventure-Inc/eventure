<?php

namespace App\Actions\Connections;

use App\Models\Connection;

class AcceptConnectionRequest
{
    /**
     * Accept a pending connection request.
     */
    public function accept(Connection $connection): void
    {
        $connection->forceFill([
            'status' => Connection::STATUS_ACCEPTED,
            'responded_at' => now(),
        ])->save();
    }
}
