<?php

namespace App\Actions\Connections;

use App\Models\Connection;
use App\Models\NotificationDismissal;
use App\Models\User;

class DismissConnectionRequest
{
    /**
     * Dismiss the notification for a pending connection request, without
     * resolving the request itself — it stays pending and can still be
     * accepted or declined later from the People page.
     */
    public function dismiss(User $user, Connection $connection): void
    {
        NotificationDismissal::dismiss($user, NotificationDismissal::TYPE_CONNECTION_REQUEST, $connection->id);
    }
}
