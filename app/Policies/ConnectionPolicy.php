<?php

namespace App\Policies;

use App\Models\Connection;
use App\Models\User;

class ConnectionPolicy
{
    /**
     * Whether the user can accept or decline this pending request. Only the
     * person who did not send it may respond to it.
     */
    public function respond(User $user, Connection $connection): bool
    {
        return $connection->isPending()
            && $connection->involvesUser($user->id)
            && $connection->requested_by !== $user->id;
    }

    /**
     * Whether the user can cancel this pending request. Only the sender may
     * cancel it before the other person responds.
     */
    public function cancel(User $user, Connection $connection): bool
    {
        return $connection->isPending() && $connection->requested_by === $user->id;
    }

    /**
     * Whether the user can remove this accepted connection.
     */
    public function remove(User $user, Connection $connection): bool
    {
        return $connection->isAccepted() && $connection->involvesUser($user->id);
    }
}
