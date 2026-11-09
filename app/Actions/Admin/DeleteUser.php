<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use Illuminate\Support\Facades\Notification;

class DeleteUser
{
    /**
     * Delete a user's account. Hosted events, their invitations/chat, and
     * the user's own connections all cascade-delete at the database level
     * (see the `events`/`connections`/`event_invitations` migrations) -
     * this is a destructive action that can affect other users' data, not
     * just the deleted user's own. The user is emailed afterwards, at the
     * address copied before deleting, since the account no longer exists
     * by the time the queued email is sent.
     */
    public function delete(User $target): void
    {
        $email = $target->email;
        $firstName = $target->first_name;

        $target->delete();

        Notification::route('mail', $email)
            ->notify(new AccountDeletedNotification($firstName));
    }
}
