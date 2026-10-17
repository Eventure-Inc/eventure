<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\NotificationDismissal;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to the login page', function () {
    $this->get('/notifications')->assertRedirect('/login');
});

test('a dismissed connection request and invitation appear in the log', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    $connection = Connection::factory()->create([
        'user_1_id' => min($user->id, $sender->id),
        'user_2_id' => max($user->id, $sender->id),
        'requested_by' => $sender->id,
    ]);
    $invitation = EventInvitation::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->post("/connections/{$connection->id}/dismiss");
    $this->actingAs($user)->post("/events/{$invitation->event_id}/invitation/dismiss");

    $this->actingAs($user)
        ->get('/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->has('connectionRequests', 1)
            ->where('connectionRequests.0.id', $connection->id)
            ->has('invitations', 1)
            ->where('invitations.0.eventId', $invitation->event_id));
});

test('a non-dismissed connection request or invitation does not appear in the log', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    Connection::factory()->create([
        'user_1_id' => min($user->id, $sender->id),
        'user_2_id' => max($user->id, $sender->id),
        'requested_by' => $sender->id,
    ]);
    EventInvitation::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->has('connectionRequests', 0)
            ->has('invitations', 0));
});

test('a dismissed item drops out of the log once it is resolved', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    $connection = Connection::factory()->create([
        'user_1_id' => min($user->id, $sender->id),
        'user_2_id' => max($user->id, $sender->id),
        'requested_by' => $sender->id,
    ]);

    $this->actingAs($user)->post("/connections/{$connection->id}/dismiss");
    $this->actingAs($user)->post("/connections/{$connection->id}/accept");

    $this->actingAs($user)
        ->get('/notifications')
        ->assertInertia(fn (Assert $page) => $page->has('connectionRequests', 0));
});

test('dismiss-all populates the log for connections and invitations but not chat', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    $connection = Connection::factory()->create([
        'user_1_id' => min($user->id, $sender->id),
        'user_2_id' => max($user->id, $sender->id),
        'requested_by' => $sender->id,
    ]);
    $invitation = EventInvitation::factory()->create(['user_id' => $user->id]);
    $chatEvent = Event::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $chatEvent->id, 'user_id' => $user->id]);
    Message::factory()->create(['event_id' => $chatEvent->id]);

    $this->actingAs($user)->post('/notifications/dismiss-all');

    $this->actingAs($user)
        ->get('/notifications')
        ->assertInertia(fn (Assert $page) => $page
            ->has('connectionRequests', 1)
            ->where('connectionRequests.0.id', $connection->id)
            ->has('invitations', 1)
            ->where('invitations.0.eventId', $invitation->event_id)
            ->missing('unreadChats'));
});

test('dismissed chat notifications never appear in the log', function () {
    $user = User::factory()->create();

    NotificationDismissal::factory()->create([
        'user_id' => $user->id,
        'dismissable_type' => NotificationDismissal::TYPE_EVENT_CHAT,
        'dismissable_id' => 1,
    ]);

    $this->actingAs($user)
        ->get('/notifications')
        ->assertInertia(fn (Assert $page) => $page->missing('unreadChats'));
});
