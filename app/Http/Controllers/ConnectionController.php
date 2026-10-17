<?php

namespace App\Http\Controllers;

use App\Actions\Connections\AcceptConnectionRequest;
use App\Actions\Connections\CancelConnectionRequest;
use App\Actions\Connections\DeclineConnectionRequest;
use App\Actions\Connections\DismissConnectionRequest;
use App\Actions\Connections\RemoveConnection;
use App\Actions\Connections\SendConnectionRequestByEmail;
use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConnectionController extends Controller
{
    /**
     * Add a person by email: a connection request, or an emailed invite.
     */
    public function store(Request $request, SendConnectionRequestByEmail $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $action->send($user, $request->only('email'));

        $status = $result instanceof EmailInvite
            ? "We've emailed {$result->email} an invite to join Eventure."
            : 'Connection request sent.';

        return redirect()->route('people.index')->with('status', $status);
    }

    /**
     * Accept a connection request that was sent to you.
     */
    public function accept(Connection $connection, AcceptConnectionRequest $action): RedirectResponse
    {
        Gate::authorize('respond', $connection);

        $action->accept($connection);

        return back()->with('status', 'Connection accepted.');
    }

    /**
     * Decline a connection request that was sent to you.
     */
    public function decline(Connection $connection, DeclineConnectionRequest $action): RedirectResponse
    {
        Gate::authorize('respond', $connection);

        $action->decline($connection);

        return back()->with('status', 'Connection request declined.');
    }

    /**
     * Dismiss the notification for a connection request sent to you,
     * without resolving it — it stays pending and answerable later.
     */
    public function dismiss(Connection $connection, Request $request, DismissConnectionRequest $action): RedirectResponse
    {
        Gate::authorize('respond', $connection);

        /** @var User $user */
        $user = $request->user();

        $action->dismiss($user, $connection);

        return back()->with('status', 'Notification dismissed.');
    }

    /**
     * Cancel a connection request you sent, before it's answered.
     */
    public function cancel(Connection $connection, CancelConnectionRequest $action): RedirectResponse
    {
        Gate::authorize('cancel', $connection);

        $action->cancel($connection);

        return back()->with('status', 'Connection request cancelled.');
    }

    /**
     * Remove an existing connection.
     */
    public function destroy(Connection $connection, RemoveConnection $action): RedirectResponse
    {
        Gate::authorize('remove', $connection);

        $action->remove($connection);

        return back()->with('status', 'Connection removed.');
    }
}
