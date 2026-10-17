<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\DismissAllNotifications;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\NotificationDismissal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationsController extends Controller
{
    /**
     * Show the notification log: dismissed-but-still-unresolved connection
     * requests and event invitations, so dismissing one from the bell
     * isn't a dead end. Chat has no log entry here — dismissing a chat
     * notification just marks it read, and the event itself stays
     * reachable from Events/Calendar regardless, so there's nothing to
     * recover.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $dismissedConnectionIds = NotificationDismissal::query()
            ->where('user_id', $user->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_CONNECTION_REQUEST)
            ->pluck('dismissable_id');

        $dismissedInvitationEventIds = NotificationDismissal::query()
            ->where('user_id', $user->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_EVENT_INVITATION)
            ->pluck('dismissable_id');

        $connectionRequests = Connection::query()
            ->involving($user)
            ->where('status', Connection::STATUS_PENDING)
            ->where('requested_by', '!=', $user->id)
            ->whereIn('id', $dismissedConnectionIds)
            ->with(['userOne', 'userTwo'])
            ->get();

        $invitations = EventInvitation::query()
            ->where('user_id', $user->id)
            ->where('status', EventInvitation::STATUS_INVITED)
            ->whereIn('event_id', $dismissedInvitationEventIds)
            ->with('event')
            ->get();

        return Inertia::render('Notifications', [
            'connectionRequests' => $connectionRequests->map(fn (Connection $connection) => [
                'id' => $connection->id,
                'name' => $this->fullName($connection->otherUser($user)),
            ])->values(),
            'invitations' => $invitations->map(fn (EventInvitation $invitation) => [
                'eventId' => $invitation->event_id,
                'eventName' => $invitation->event->name,
            ])->values(),
        ]);
    }

    /**
     * Dismiss every notification currently shown in the bell for this
     * user in one request — same non-resolving dismissal each item's
     * own ✕ already performs, just for all of them at once.
     */
    public function dismissAll(Request $request, DismissAllNotifications $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $action->dismiss($user);

        return back()->with('status', 'All notifications dismissed.');
    }

    /**
     * Mark one of the user's activity notifications as read.
     */
    public function markRead(Request $request, string $notification): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()->findOrFail($notification)->markAsRead();

        return back();
    }

    private function fullName(User $user): string
    {
        return $user->display_name ?? "{$user->first_name} {$user->last_name}";
    }
}
