<?php

namespace App\Actions\Connections;

use App\Models\EmailInvite;

class CancelEmailInvite
{
    /**
     * Cancel an email invite you sent, before it's accepted. Cancelling
     * deletes the invite, so the same address is free to be invited again
     * later.
     */
    public function cancel(EmailInvite $invite): void
    {
        $invite->delete();
    }
}
