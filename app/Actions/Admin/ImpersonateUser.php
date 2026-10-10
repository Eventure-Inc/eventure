<?php

namespace App\Actions\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class ImpersonateUser
{
    /**
     * Start impersonating a user: remember the admin's id in the session,
     * then log in as the target.
     */
    public function start(User $admin, User $target): void
    {
        session(['impersonator_id' => $admin->id]);
        Auth::login($target);
        session()->regenerate();
    }

    /**
     * Stop impersonating: log back in as the admin who started it.
     */
    public function stop(): User
    {
        $impersonatorId = session()->pull('impersonator_id');

        abort_unless($impersonatorId, 403);

        $admin = User::findOrFail((int) $impersonatorId);
        Auth::login($admin);
        session()->regenerate();

        return $admin;
    }
}
