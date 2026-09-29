<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class PeopleController extends Controller
{
    /**
     * Show the People page: incoming requests, outgoing requests, and
     * existing connections, plus the tools for adding someone new.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $connections = Connection::query()
            ->involving($user)
            ->with(['userOne', 'userTwo', 'requester'])
            ->get();

        $incoming = $connections
            ->filter(fn (Connection $connection) => $connection->isPending() && $connection->requested_by !== $user->id)
            ->map(fn (Connection $connection) => $this->presentConnection($connection, $user))
            ->values();

        $outgoing = $connections
            ->filter(fn (Connection $connection) => $connection->isPending() && $connection->requested_by === $user->id)
            ->map(fn (Connection $connection) => $this->presentConnection($connection, $user))
            ->values();

        $accepted = $connections
            ->filter(fn (Connection $connection) => $connection->isAccepted())
            ->map(fn (Connection $connection) => $this->presentConnection($connection, $user))
            ->sortBy('lastName')
            ->values();

        return Inertia::render('People', [
            'incoming' => $incoming,
            'outgoing' => $outgoing,
            'connections' => $accepted,
            'counts' => [
                'connections' => $accepted->count(),
                'incomingRequests' => $incoming->count(),
            ],
            'inviteLink' => URL::to('/i/'.$user->invite_token),
            'unacceptedInviteCount' => $user->sentEmailInvites()->whereNull('accepted_at')->count(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Show the email invites this user has sent that haven't been accepted yet.
     */
    public function invites(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $invites = $user->sentEmailInvites()
            ->whereNull('accepted_at')
            ->orderByDesc('sent_at')
            ->get()
            ->map(fn (EmailInvite $invite) => [
                'id' => $invite->id,
                'email' => $invite->email,
                'sentAt' => $invite->sent_at->toIso8601String(),
                'expiresAt' => $invite->expires_at->toIso8601String(),
                'isExpired' => $invite->isExpired(),
            ]);

        return Inertia::render('PeopleInvites', [
            'invites' => $invites,
        ]);
    }

    /**
     * Shape a connection into the other person's details, from this user's
     * point of view.
     *
     * @return array{
     *     connectionId: int,
     *     firstName: string,
     *     lastName: string,
     *     displayName: string|null,
     *     status: string,
     *     requestedByMe: bool,
     *     source: string|null,
     *     requestedAt: string,
     * }
     */
    private function presentConnection(Connection $connection, User $user): array
    {
        $other = $connection->otherUser($user);

        return [
            'connectionId' => $connection->id,
            'firstName' => $other->first_name,
            'lastName' => $other->last_name,
            'displayName' => $other->display_name,
            'status' => $connection->status,
            'requestedByMe' => $connection->requested_by === $user->id,
            'source' => $connection->source,
            'requestedAt' => $connection->requested_at->toIso8601String(),
        ];
    }
}
