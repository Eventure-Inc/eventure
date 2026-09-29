<?php

namespace App\Http\Controllers;

use App\Actions\Connections\CancelEmailInvite;
use App\Models\EmailInvite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class EmailInviteController extends Controller
{
    /**
     * Cancel an email invite you sent, before it's accepted.
     */
    public function destroy(EmailInvite $emailInvite, CancelEmailInvite $action): RedirectResponse
    {
        Gate::authorize('cancel', $emailInvite);

        $action->cancel($emailInvite);

        return back()->with('status', 'Invite cancelled.');
    }
}
