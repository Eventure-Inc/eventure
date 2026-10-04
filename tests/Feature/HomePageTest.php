<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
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

test('upcoming events include ones you host, are going to, or are waitlisted for', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id]);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $waitlisted = EventInvitation::factory()->waitlisted(2)->create(['user_id' => $user->id])->event;

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingEvents', 3)
            ->where('upcomingEvents', fn ($events) => collect($events)->pluck('id')->sort()->values()->all()
                === collect([$hosted->id, $going->id, $waitlisted->id])->sort()->values()->all()));
});

test('upcoming events leave out declined, past, and cancelled events', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->declined()->create(['user_id' => $user->id]);
    Event::factory()->past()->create(['host_id' => $user->id]);
    Event::factory()->cancelled()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingEvents', 0));
});

test('unanswered invitations appear under awaiting your reply', function () {
    $user = User::factory()->create();
    $invitation = EventInvitation::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->has('awaitingReply', 1)
            ->where('awaitingReply.0.id', $invitation->event_id)
            ->has('upcomingEvents', 0));
});

test('event times are shown in the viewer timezone', function () {
    $user = User::factory()->create(['timezone' => 'America/Detroit']);
    Event::factory()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-01-16 00:00:00',
        'ends_at' => '2030-01-16 03:00:00',
    ]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('upcomingEvents.0.startsAt', 'Tue, Jan 15 · 7:00 pm'));
});
