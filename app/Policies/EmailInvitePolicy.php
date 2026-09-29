<?php

namespace App\Policies;

use App\Models\EmailInvite;
use App\Models\User;

class EmailInvitePolicy
{
    /**
     * Whether the user can cancel this email invite. Only the person who
     * sent it may cancel it, and only before it's been accepted.
     */
    public function cancel(User $user, EmailInvite $invite): bool
    {
        return $invite->inviter_id === $user->id && ! $invite->isAccepted();
    }
}
