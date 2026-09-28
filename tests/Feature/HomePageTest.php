<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an authenticated, verified user sees the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});

test('an authenticated, unverified user is redirected to the verify email page', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect('/email/verify');
});
