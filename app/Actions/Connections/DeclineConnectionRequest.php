<?php

namespace App\Actions\Connections;

use App\Models\Connection;

class DeclineConnectionRequest
{
    /**
     * Decline a pending connection request. Declining removes the request
     * entirely, so the same two people are free to request again later.
     */
    public function decline(Connection $connection): void
    {
        $connection->delete();
    }
}
