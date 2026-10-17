<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\NotificationDismissal;
use App\Models\User;
use App\Notifications\AttendeeLeftNotification;
use Inertia\Testing\AssertableInertia as Assert;

test('the count is 0 for a user with nothing pending', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('a pending incoming connection request is counted, but not an outgoing or accepted one', function () {
    $user = User::factory()->create();
    $incoming = User::factory()->create();
    $outgoing = User::factory()->create();
    $accepted = User::factory()->create();

    Connection::factory()->create(['user_1_id' => min($user->id, $incoming->id), 'user_2_id' => max($user->id, $incoming->id), 'requested_by' => $incoming->id]);
    Connection::factory()->create(['user_1_id' => min($user->id, $outgoing->id), 'user_2_id' => max($user->id, $outgoing->id), 'requested_by' => $user->id]);
    Connection::factory()->accepted()->create(['user_1_id' => min($user->id, $accepted->id), 'user_2_id' => max($user->id, $accepted->id)]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 1));
});

test('activity notifications count toward the bell and can be dismissed', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    $host->notify(new AttendeeLeftNotification($event, User::factory()->create()));

    $this->actingAs($host)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 1));

    $id = $host->unreadNotifications()->sole()->id;

    $this->actingAs($host)->post("/notifications/{$id}/read");

    expect($host->unreadNotifications()->count())->toBe(0);
});

test('a user cannot dismiss someone else\'s notification', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    $host->notify(new AttendeeLeftNotification($event, User::factory()->create()));
    $id = $host->unreadNotifications()->sole()->id;

    $this->actingAs(User::factory()->create())
        ->post("/notifications/{$id}/read")
        ->assertNotFound();

    expect($host->unreadNotifications()->count())->toBe(1);
});

test('an unanswered event invitation is counted, but not one already answered', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->create(['user_id' => $user->id]);
    EventInvitation::factory()->going()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 1));
});

test('an unread user message counts for an active participant, but not a declined one', function () {
    $event = Event::factory()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    $declined = EventInvitation::factory()->declined()->create(['event_id' => $event->id])->user;
    Message::factory()->create(['event_id' => $event->id]);

    $this->actingAs($going)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 1));

    $this->actingAs($declined)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('a system message does not count as unread chat', function () {
    $event = Event::factory()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    Message::factory()->system()->create(['event_id' => $event->id]);

    $this->actingAs($going)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('visiting an event marks its chat read and drops the count', function () {
    $event = Event::factory()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    Message::factory()->create(['event_id' => $event->id]);

    $this->actingAs($going)->get("/events/{$event->id}");

    expect(
        NotificationDismissal::query()
            ->where('user_id', $going->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_EVENT_CHAT)
            ->where('dismissable_id', $event->id)
            ->exists()
    )->toBeTrue();

    $this->actingAs($going)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('dismissing an event chat notification without visiting the event works for any viewer', function () {
    $event = Event::factory()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    Message::factory()->create(['event_id' => $event->id]);

    $this->actingAs($going)
        ->post("/events/{$event->id}/chat-read")
        ->assertRedirect();

    $this->actingAs($going)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('dismissing a connection request removes it from the bell without resolving it', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    $connection = Connection::factory()->create(['user_1_id' => min($user->id, $sender->id), 'user_2_id' => max($user->id, $sender->id), 'requested_by' => $sender->id]);

    $this->actingAs($user)
        ->post("/connections/{$connection->id}/dismiss")
        ->assertRedirect();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));

    expect($connection->fresh()->isPending())->toBeTrue();

    // still shows up for the sender, who never dismissed it.
    $this->actingAs($sender)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));
});

test('dismissing an event invitation removes it from the bell without answering it', function () {
    $invitation = EventInvitation::factory()->create();

    $this->actingAs($invitation->user)
        ->post("/events/{$invitation->event_id}/invitation/dismiss")
        ->assertRedirect();

    $this->actingAs($invitation->user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));

    expect($invitation->fresh()->status)->toBe(EventInvitation::STATUS_INVITED);
});

test('only the recipient of a pending connection request can dismiss it', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $outsider = User::factory()->create();
    $connection = Connection::factory()->create(['user_1_id' => min($sender->id, $recipient->id), 'user_2_id' => max($sender->id, $recipient->id), 'requested_by' => $sender->id]);

    $this->actingAs($sender)->post("/connections/{$connection->id}/dismiss")->assertForbidden();
    $this->actingAs($outsider)->post("/connections/{$connection->id}/dismiss")->assertForbidden();
});

test('only the invitee can dismiss their own invitation notification', function () {
    $invitation = EventInvitation::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->post("/events/{$invitation->event_id}/invitation/dismiss")
        ->assertNotFound();
});

test('dismissing all notifications clears the bell without resolving anything', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    $connection = Connection::factory()->create(['user_1_id' => min($user->id, $sender->id), 'user_2_id' => max($user->id, $sender->id), 'requested_by' => $sender->id]);
    $invitation = EventInvitation::factory()->create(['user_id' => $user->id]);
    $chatEvent = Event::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $chatEvent->id, 'user_id' => $user->id]);
    Message::factory()->create(['event_id' => $chatEvent->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 3));

    $this->actingAs($user)
        ->post('/notifications/dismiss-all')
        ->assertRedirect();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 0));

    expect($connection->fresh()->isPending())->toBeTrue();
    expect($invitation->fresh()->status)->toBe(EventInvitation::STATUS_INVITED);
});

test('dismissing all notifications only affects the acting user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $sender = User::factory()->create();
    Connection::factory()->create(['user_1_id' => min($user->id, $sender->id), 'user_2_id' => max($user->id, $sender->id), 'requested_by' => $sender->id]);
    EventInvitation::factory()->create(['user_id' => $otherUser->id]);

    $this->actingAs($user)->post('/notifications/dismiss-all')->assertRedirect();

    $this->actingAs($otherUser)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('notifications.count', 1));
});

test('notifications dropdown is absent on a full visit and only resolves on a partial reload', function () {
    $user = User::factory()->create();
    $sender = User::factory()->create();
    Connection::factory()->create(['user_1_id' => min($user->id, $sender->id), 'user_2_id' => max($user->id, $sender->id), 'requested_by' => $sender->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->missing('notifications.dropdown')
            ->reloadOnly('notifications.dropdown', fn (Assert $page) => $page
                ->has('notifications.dropdown.connectionRequests', 1)));
});
