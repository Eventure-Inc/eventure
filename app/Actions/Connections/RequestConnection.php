<?php

namespace App\Actions\Connections;

use App\Models\Connection;
use App\Models\User;
use App\Notifications\ConnectionRequestNotification;
use Illuminate\Validation\ValidationException;

class RequestConnection
{
    public function __construct(private AcceptConnectionRequest $acceptConnectionRequest) {}

    /**
     * Request a connection between two users, applying the project's rules for
     * duplicate and mutual requests.
     *
     * If no connection exists yet, this creates a pending one. If the other
     * party already sent a request to this same pair, that request is treated
     * as accepted instead of creating a second, conflicting row. Requesting
     * again in the same direction, or requesting an already-accepted
     * connection, is a no-op.
     *
     * @throws ValidationException
     */
    public function request(User $requestedBy, User $target, ?string $source = null): Connection
    {
        if ($requestedBy->id === $target->id) {
            throw ValidationException::withMessages([
                'email' => __('You can\'t connect with yourself.'),
            ]);
        }

        [$userOneId, $userTwoId] = Connection::pairIds($requestedBy->id, $target->id);

        $connection = Connection::query()
            ->where('user_1_id', $userOneId)
            ->where('user_2_id', $userTwoId)
            ->first();

        if ($connection === null) {
            $connection = Connection::create([
                'user_1_id' => $userOneId,
                'user_2_id' => $userTwoId,
                'requested_by' => $requestedBy->id,
                'source' => $source,
            ]);

            $target->notify(new ConnectionRequestNotification($requestedBy));

            return $connection;
        }

        if ($connection->isAccepted() || $connection->requested_by === $requestedBy->id) {
            return $connection;
        }

        $this->acceptConnectionRequest->accept($connection);

        return $connection->refresh();
    }
}
