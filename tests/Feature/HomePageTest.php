<?php

use App\Models\Connection;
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

test('the home page lists only accepted connections for the invite picker', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create(['first_name' => 'Ellen']);
    $pending = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $user->id, 'user_2_id' => $friend->id]);
    Connection::factory()->create(['user_1_id' => $user->id, 'user_2_id' => $pending->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('inviteableConnections', 1)
            ->where('inviteableConnections.0.id', $friend->id)
            ->where('inviteableConnections.0.firstName', 'Ellen'));
});

test('the invite picker does not expose connection emails', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $user->id, 'user_2_id' => $friend->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->missing('inviteableConnections.0.email'));
});
