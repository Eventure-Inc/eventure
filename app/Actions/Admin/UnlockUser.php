<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Notifications\AccountUnlockedNotification;

class UnlockUser
{
    /**
     * Unlock a user's account, so they can log in again, and email them to
     * say so.
     *
     * Returns whether it was actually unlocked: false when it wasn't locked.
     */
    public function unlock(User $target): bool
    {
        if (! $target->isLocked()) {
            return false;
        }

        $target->forceFill(['locked_at' => null])->save();
        $target->notify(new AccountUnlockedNotification);

        return true;

    }
}
