<?php

namespace App\Actions\Events;

use App\Models\EventInvitation;
use App\Models\NotificationDismissal;
use App\Models\User;

class DismissEventInvitation
{
    /**
     * Dismiss the notification for an unanswered event invitation, without
     * answering it — it stays invited and can still be accepted or
     * declined later from the event page.
     */
    public function dismiss(User $user, EventInvitation $invitation): void
    {
        NotificationDismissal::dismiss($user, NotificationDismissal::TYPE_EVENT_INVITATION, $invitation->event_id);
    }
}
