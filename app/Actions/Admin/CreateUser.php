<?php

namespace App\Actions\Admin;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateUser
{
    use PasswordValidationRules;

    /**
     * Create a user account from the admin user list.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users'),
            ],
            'password' => $this->passwordRules(),
            'is_admin' => ['required', 'boolean'],
            'email_verified' => ['required', 'boolean'],
        ])->validate();

        $user = new User;
        $user->forceFill([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'display_name' => $validated['display_name'] ?? null,
            'phone_number' => $validated['phone_number'] ?? null,
            'timezone' => $validated['timezone'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_admin' => $validated['is_admin'],
            'email_verified_at' => $validated['email_verified'] ? now() : null,
        ])->save();

        return $user;
    }
}
