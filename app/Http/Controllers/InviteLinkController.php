<?php

namespace App\Http\Controllers;

use App\Actions\Connections\CompleteEmailInviteSignup;
use App\Actions\Connections\RequestConnection;
use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InviteLinkController extends Controller
{
    /**
     * Resolve a referral link. The token is either an `EmailInvite` sent to
     * one address, or a user's own reusable personal invite token.
     */
    public function show(
        Request $request,
        string $token,
        RequestConnection $requestConnection,
        CompleteEmailInviteSignup $completeEmailInviteSignup,
    ): RedirectResponse {
        $invite = EmailInvite::where('token', $token)->first();

        if ($invite !== null) {
            return $this->handleEmailInvite($request, $invite, $completeEmailInviteSignup);
        }

        $inviter = User::where('invite_token', $token)->first();

        if ($inviter !== null) {
            return $this->handlePersonalLink($request, $inviter, $requestConnection);
        }

        return $this->invalidTokenResponse($request);
    }

    private function handleEmailInvite(Request $request, EmailInvite $invite, CompleteEmailInviteSignup $action): RedirectResponse
    {
        if ($invite->isAccepted() || $invite->isExpired()) {
            return $this->invalidTokenResponse($request);
        }

        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            $request->session()->put('referral_email_invite_id', $invite->id);

            return redirect()->route('register');
        }

        if ($user->id === $invite->inviter_id) {
            return $this->invalidTokenResponse($request, __('That\'s your own invite link.'));
        }

        $action->complete($invite, $user);

        return redirect()->route('people.index')
            ->with('status', "You're now connected with {$invite->inviter->first_name}.");
    }

    private function handlePersonalLink(Request $request, User $inviter, RequestConnection $action): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            $request->session()->put('referral_inviter_id', $inviter->id);

            return redirect()->route('register');
        }

        if ($user->id === $inviter->id) {
            return $this->invalidTokenResponse($request, __('That\'s your own invite link.'));
        }

        $action->request($user, $inviter, source: 'personal_link');

        return redirect()->route('people.index')
            ->with('status', "Connection request sent to {$inviter->first_name}.");
    }

    private function invalidTokenResponse(Request $request, ?string $message = null): RedirectResponse
    {
        $message ??= __('That invite link isn\'t valid or has expired.');

        if ($request->user() === null) {
            return redirect()->route('login')->with('status', $message);
        }

        return redirect()->route('people.index')->with('status', $message);
    }
}
