<?php

namespace App\Actions\Profile;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DeleteAccount
{
    /**
     * Validate that the given password matches the user's current password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function ensurePasswordIsCorrect(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => ['required', 'string', 'current_password'],
        ])->validateWithBag('deleteAccount');
    }

    /**
     * Permanently delete the user's account.
     */
    public function delete(User $user): void
    {
        $user->delete();
    }
}
