<?php

namespace App\Listeners;

use App\Actions\Connections\CompleteEmailInviteSignup;
use App\Actions\Connections\RequestConnection;
use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Session;

class CreatePendingConnectionFromReferral
{
    public function __construct(
        private RequestConnection $requestConnection,
        private CompleteEmailInviteSignup $completeEmailInviteSignup,
    ) {}

    /**
     * After a new user registers, finish whichever referral link brought
     * them here, if any. `InviteLinkController` stashes exactly one of these
     * session keys for a guest before sending them to the registration page.
     */
    public function handle(Registered $event): void
    {
        /** @var User $newUser */
        $newUser = $event->user;

        $emailInviteId = Session::pull('referral_email_invite_id');
        $inviterId = Session::pull('referral_inviter_id');

        if ($emailInviteId !== null) {
            $this->completeFromEmailInvite((int) $emailInviteId, $newUser);
        } elseif ($inviterId !== null) {
            $this->completeFromPersonalLink((int) $inviterId, $newUser);
        }
    }

    /**
     * The email-invite path: only completes if the invite is still valid and
     * was sent to the address the new account actually registered with.
     * Clicking the emailed link already proves control of that mailbox, so
     * this path also skips the normal email verification step.
     */
    private function completeFromEmailInvite(int $emailInviteId, User $newUser): void
    {
        $invite = EmailInvite::find($emailInviteId);

        if ($invite === null || $invite->isAccepted() || $invite->isExpired()) {
            return;
        }

        if (strcasecmp($invite->email, $newUser->email) !== 0) {
            return;
        }

        $this->completeEmailInviteSignup->complete($invite, $newUser);

        $newUser->forceFill(['email_verified_at' => now()])->save();
    }

    /**
     * The personal-link path: the new user is the requester, so the link
     * owner sees and approves the resulting connection. Normal email
     * verification still applies, since a personal link isn't tied to any
     * one address.
     */
    private function completeFromPersonalLink(int $inviterId, User $newUser): void
    {
        $inviter = User::find($inviterId);

        if ($inviter === null) {
            return;
        }

        $this->requestConnection->request($newUser, $inviter, source: 'personal_link');
    }
}
