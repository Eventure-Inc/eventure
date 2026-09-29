<?php

namespace App\Actions\Connections;

use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use App\Notifications\EmailInviteNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SendConnectionRequestByEmail
{
    public function __construct(private RequestConnection $requestConnection) {}

    /**
     * Add a person by email. An existing account receives a connection
     * request; anyone else receives an emailed invite carrying a referral
     * token that lets them sign up and connect.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function send(User $sender, array $input): Connection|EmailInvite
    {
        $validated = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255'],
        ])->validate();

        $email = $validated['email'];

        if (strcasecmp($email, $sender->email) === 0) {
            throw ValidationException::withMessages([
                'email' => __('You can\'t add yourself.'),
            ]);
        }

        $existingUser = User::where('email', $email)->first();

        if ($existingUser !== null) {
            return $this->requestConnection->request($sender, $existingUser, source: 'email');
        }

        $invite = EmailInvite::create([
            'inviter_id' => $sender->id,
            'email' => $email,
        ]);

        Notification::route('mail', $email)->notify(new EmailInviteNotification($invite));

        return $invite;
    }
}
