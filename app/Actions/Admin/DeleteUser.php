<?php

namespace App\Actions\Admin;

use App\Models\User;

class DeleteUser
{
    /**
     * Delete a user's account. Hosted events, their invitations/chat, and
     * the user's own connections all cascade-delete at the database level
     * (see the `events`/`connections`/`event_invitations` migrations) -
     * this is a destructive action that can affect other users' data, not
     * just the deleted user's own.
     */
    public function delete(User $target): void
    {
        $target->delete();
    }
}
