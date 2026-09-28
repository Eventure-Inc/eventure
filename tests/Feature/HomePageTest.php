<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an authenticated user sees the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});
