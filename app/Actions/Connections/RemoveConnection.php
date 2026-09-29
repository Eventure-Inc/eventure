<?php

namespace App\Actions\Connections;

use App\Models\Connection;

class RemoveConnection
{
    /**
     * Remove an existing, accepted connection.
     *
     * This intentionally does nothing to any event RSVPs the two people
     * share, per the project's decision that removing a connection keeps
     * existing RSVPs in place. That decision has no effect yet since events
     * don't exist, but nothing here should need to change once they do.
     */
    public function remove(Connection $connection): void
    {
        $connection->delete();
    }
}
