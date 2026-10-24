<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Notifications\AccountLockedNotification;

class LockUser
{
    /**
     * Lock a user's account, so they can't log in until an admin unlocks
     * it, and email them to say so.
     *
     * Returns whether it was actually locked: false when it already was.
     */
    public function lock(User $target): bool
    {
        if ($target->isLocked()) {
            return false;
        }

        $target->forceFill(['locked_at' => now()])->save();
        $target->notify(new AccountLockedNotification);

        return true;
    }
}
