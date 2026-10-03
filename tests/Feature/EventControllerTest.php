<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\User;

test('guests are sent to the login page', function () {
    $this->post('/events', [])->assertRedirect('/login');
});

test('users with unverified email cannot create events', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post('/events', [])->assertRedirect(route('verification.notice'));

    expect(Event::count())->toBe(0);
});

test('a verified user can create an event and invite a connection', function () {
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $this->actingAs($host)
        ->from('/')
        ->post('/events', [
            'name' => 'Board game night',
            'location' => "Tyler's place",
            'starts_at' => now()->addWeek()->format('Y-m-d H:i'),
            'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d H:i'),
            'reminder_offset' => 60,
            'invitee_ids' => [$friend->id],
        ])
        ->assertRedirect('/')
        ->assertSessionHas('status');

    expect(Event::first()->invitees->first()->is($friend))->toBeTrue();
});

test('invalid input is sent back with errors', function () {
    $host = User::factory()->create();

    $this->actingAs($host)
        ->from('/')
        ->post('/events', ['name' => ''])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['name', 'location', 'starts_at', 'ends_at']);

    expect(Event::count())->toBe(0);
});
