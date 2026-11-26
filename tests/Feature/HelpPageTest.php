<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest can read the help page', function () {
    $this->get('/help')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Help')
            ->where('auth.user', null)
        );
});

test('a signed-in user can read the help page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/help')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Help')
            ->where('auth.user.id', $user->id)
        );
});
