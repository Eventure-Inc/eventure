<?php

namespace App\Actions\Events;

use App\Models\EventInvitation;

class DeclineEventInvitation
{
    /**
     * Decline an event invitation.
     */
    public function decline(EventInvitation $invitation): void
    {
        $invitation->forceFill([
            'status' => EventInvitation::STATUS_DECLINED,
            'responded_at' => now(),
        ])->save();
    }
}
