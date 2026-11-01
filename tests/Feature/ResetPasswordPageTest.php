<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

test('the reset password page renders with the token and email from the link', function () {
    $this->get('/reset-password/abc123?email=test@example.com')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ResetPassword')
            ->where('token', 'abc123')
            ->where('email', 'test@example.com')
        );
});

test('a valid token resets the password and redirects to login', function () {
    $user = User::factory()->create(['password' => 'old-password']);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Valid-Pass-123!',
        'password_confirmation' => 'Valid-Pass-123!',
    ])->assertRedirect('/login')
        ->assertSessionHas('status');

    expect(Hash::check('Valid-Pass-123!', $user->fresh()->password))->toBeTrue();
});

test('an invalid token fails validation and leaves the password unchanged', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->post('/reset-password', [
        'token' => 'not-a-real-token',
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('an authenticated user is redirected away from the reset password page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/reset-password/abc123')
        ->assertRedirect('/');
});
