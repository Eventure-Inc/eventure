<?php

namespace App\Http\Controllers;

use App\Actions\Events\CreateEvent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    /**
     * Create an event and invite the chosen connections.
     */
    public function store(Request $request, CreateEvent $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $action->create($user, $request->only([
            'name',
            'description',
            'location',
            'starts_at',
            'ends_at',
            'capacity',
            'reminder_offset',
            'invitee_ids',
        ]));

        return back()->with('status', 'Event created and invitations sent.');
    }
}
