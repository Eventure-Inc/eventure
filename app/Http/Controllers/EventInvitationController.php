<?php

namespace App\Http\Controllers;

use App\Actions\Events\AcceptEventInvitation;
use App\Actions\Events\DeclineEventInvitation;
use App\Actions\Events\DismissEventInvitation;
use App\Actions\Events\InviteToEvent;
use App\Actions\Events\LeaveEvent;
use App\Actions\Events\RemoveEventInvitee;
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

        $status = $action->accept($invitation);

        return back()->with('status', $status === EventInvitation::STATUS_WAITLISTED
            ? "This event is full, so you're on the waitlist."
            : "You're going.");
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
     * Dismiss the notification for an unanswered invitation, without
     * answering it — it stays invited and answerable later.
     */
    public function dismiss(Event $event, Request $request, DismissEventInvitation $action): RedirectResponse
    {
        $invitation = $this->invitationFor($event, $request);

        Gate::authorize('respond', $invitation);

        /** @var User $user */
        $user = $request->user();

        $action->dismiss($user, $invitation);

        return back()->with('status', 'Notification dismissed.');
    }

    /**
     * Withdraw from this event after having accepted or been waitlisted.
     */
    public function cancel(Event $event, Request $request, LeaveEvent $action): RedirectResponse
    {
        $invitation = $this->invitationFor($event, $request);

        Gate::authorize('withdraw', $invitation);

        $action->leave($invitation);

        return back()->with('status', "You've left this event.");
    }

    /**
     * Invite more connections to an already-created event.
     */
    public function store(Event $event, Request $request, InviteToEvent $action): RedirectResponse
    {
        Gate::authorize('update', $event);

        /** @var User $host */
        $host = $request->user();

        $action->invite($host, $event, $request->only('invitee_ids'));

        return back()->with('status', 'Invitations sent.');
    }

    /**
     * Remove an invitee from this event, however far they'd gotten.
     */
    public function destroy(Event $event, User $user, RemoveEventInvitee $action): RedirectResponse
    {
        Gate::authorize('update', $event);

        $invitation = $event->invitations()->where('user_id', $user->id)->firstOrFail();
        $invitation->setRelation('event', $event);

        $action->remove($invitation);

        return back()->with('status', 'Invitation removed.');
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
