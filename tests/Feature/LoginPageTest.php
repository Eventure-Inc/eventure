<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the login page renders with password reset enabled', function () {
    $this->get('/login')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->where('canResetPassword', true)
            ->where('status', null)
        );
});

test('a guest can sign in with valid credentials', function () {
    $user = User::factory()->create(['password' => 'password']);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
});

test('an authenticated user is redirected away from the login page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/login')
        ->assertRedirect('/');
});
