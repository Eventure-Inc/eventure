<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Show the home page, with the connections the create-event modal can invite.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $inviteableConnections = Connection::query()
            ->involving($user)
            ->where('status', Connection::STATUS_ACCEPTED)
            ->with(['userOne', 'userTwo'])
            ->get()
            ->map(fn (Connection $connection) => $connection->otherUser($user))
            ->sortBy('first_name')
            ->map(fn (User $person) => [
                'id' => $person->id,
                'firstName' => $person->first_name,
                'lastName' => $person->last_name,
                'displayName' => $person->display_name,
            ])
            ->values();

        return Inertia::render('Home', [
            'inviteableConnections' => $inviteableConnections,
            'status' => $request->session()->get('status'),
        ]);
    }
}
