<?php

namespace App\Http\Controllers;

use App\Actions\Admin\ImpersonateUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ImpersonationController extends Controller
{
    /**
     * Start impersonating a user.
     */
    public function store(Request $request, User $user, ImpersonateUser $action): RedirectResponse
    {
        Gate::authorize('impersonate', $user);

        /** @var User $admin */
        $admin = $request->user();

        $action->start($admin, $user);

        return redirect()->route('home')->with('status', "You're now viewing Eventure as {$user->first_name}.");
    }

    /**
     * Stop impersonating and return to the admin's own account.
     */
    public function destroy(ImpersonateUser $action): RedirectResponse
    {
        $action->stop();

        return redirect()->route('admin.users.index')->with('status', "You're back to your own account.");
    }
}
