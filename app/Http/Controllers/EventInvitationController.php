<?php

namespace App\Http\Controllers;

use App\Actions\Events\AcceptEventInvitation;
use App\Actions\Events\CancelEventInvitation;
use App\Actions\Events\DeclineEventInvitation;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EventInvitationController extends Controller
{
    /**
     * Accept an invitation to this event.
     */
    public function accept(Event $event, Request $request, AcceptEventInvitation $action): RedirectResponse
    {
        $invitation = $this->invitationFor($event, $request);

        Gate::authorize('respond', $invitation);

        $action->accept($invitation);

        return back()->with('status', "You're going.");
    }

    /**
     * Decline an invitation to this event.
     */
    public function decline(Event $event, Request $request, DeclineEventInvitation $action): RedirectResponse
    {
        $invitation = $this->invitationFor($event, $request);

        Gate::authorize('respond', $invitation);

        $action->decline($invitation);

        return back()->with('status', 'Invitation declined.');
    }

    /**
     * Withdraw from this event after having accepted or been waitlisted.
     */
    public function cancel(Event $event, Request $request, CancelEventInvitation $action): RedirectResponse
    {
        $invitation = $this->invitationFor($event, $request);

        Gate::authorize('withdraw', $invitation);

        $action->cancel($invitation);

        return back()->with('status', "You've left this event.");
    }

    /**
     * The current user's invitation to this event.
     */
    private function invitationFor(Event $event, Request $request): EventInvitation
    {
        /** @var User $user */
        $user = $request->user();

        $invitation = $event->invitations()->where('user_id', $user->id)->firstOrFail();
        $invitation->setRelation('event', $event);

        return $invitation;
    }
}
