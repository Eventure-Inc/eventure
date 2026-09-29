<?php

namespace App\Actions\Connections;

use App\Models\Connection;

class CancelConnectionRequest
{
    /**
     * Cancel a connection request you sent, before the other person responds.
     *
     * Kept as its own action rather than reusing decline, since sender- and
     * recipient-initiated cancellation represent different intents and may
     * diverge later (for example, notifying the recipient only on decline).
     */
    public function cancel(Connection $connection): void
    {
        $connection->delete();
    }
}
