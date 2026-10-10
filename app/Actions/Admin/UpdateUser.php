<?php

namespace App\Actions\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    /**
     * Update a user's account details, as an admin editing someone else's
     * (or their own) account from the admin user list.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $actingAdmin, User $target, array $input): User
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
                Rule::unique('users')->ignore($target->id),
            ],
            'is_admin' => ['required', 'boolean'],
            'email_verified' => ['required', 'boolean'],
        ])->validate();

        if ($actingAdmin->is($target) && ! $validated['is_admin']) {
            throw ValidationException::withMessages([
                'is_admin' => __("You can't remove your own admin access."),
            ]);
        }

        $target->forceFill([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'display_name' => $validated['display_name'] ?? null,
            'phone_number' => $validated['phone_number'] ?? null,
            'timezone' => $validated['timezone'],
            'email' => $validated['email'],
            'is_admin' => $validated['is_admin'],
            'email_verified_at' => $validated['email_verified']
                ? ($target->email_verified_at ?? now())
                : null,
        ])->save();

        return $target;
    }
}
