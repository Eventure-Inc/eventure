<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an authenticated, verified user sees the profile page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/profile')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Profile')
            ->where('status', null)
        );
});

test('an unverified user is redirected to the verify email page', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/profile')
        ->assertRedirect('/email/verify');
});

test('a guest is redirected to login', function () {
    $this->get('/profile')->assertRedirect('/login');
});
