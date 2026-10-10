<?php

namespace App\Http\Controllers;

use App\Actions\Events\SendMessage;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    /**
     * Post a chat message to an event.
     */
    public function store(Request $request, Event $event, SendMessage $action): RedirectResponse
    {
        Gate::authorize('chat', $event);

        /** @var User $user */
        $user = $request->user();

        $action->send($event, $user, $request->only('body'));

        return back();
    }
}
