<?php

namespace App\Actions\Connections;

use App\Models\EmailInvite;
use App\Models\User;

class CompleteEmailInviteSignup
{
    public function __construct(private RequestConnection $requestConnection) {}

    /**
     * Mark an email invite as accepted by a newly registered user, and send
     * the original inviter a pending connection request. The inviter is the
     * requester here, so the new user is the one who sees and approves it.
     */
    public function complete(EmailInvite $invite, User $newUser): void
    {
        $invite->forceFill([
            'accepted_at' => now(),
            'accepted_user_id' => $newUser->id,
        ])->save();

        $this->requestConnection->request($invite->inviter, $newUser, source: 'email_invite');
    }
}
