<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

class AuthenticateUser
{
    /**
     * Log a user in, unless an admin has locked their account. How often
     * someone can try is limited separately, by the "login" rate limiter
     * in FortifyServiceProvider.
     *
     * @throws ValidationException
     */
    public function authenticate(Request $request): ?User
    {
        $user = User::query()
            ->where('email', (string) $request->input(Fortify::username()))
            ->first();

        if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
            return null;
        }

        if ($user->isLocked()) {
            throw ValidationException::withMessages([
                Fortify::username() => __('This account has been locked. Contact an administrator for help.'),
            ]);
        }

        return $user;
    }
}
