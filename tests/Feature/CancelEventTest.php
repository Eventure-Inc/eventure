<?php

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventCancelledNotification;
use Illuminate\Support\Facades\Notification;

test('guests are sent to the login page', function () {
    $event = Event::factory()->create();

    $this->delete("/events/{$event->id}")->assertRedirect('/login');
});

test('only the host can cancel an event', function () {
    $event = Event::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->delete("/events/{$event->id}")
        ->assertForbidden();
});

test('an event cannot be cancelled after it has ended', function () {
    $event = Event::factory()->past()->create();

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}")
        ->assertForbidden();
});

test('an already-cancelled event cannot be cancelled again', function () {
    $event = Event::factory()->cancelled()->create();

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}")
        ->assertForbidden();
});

test('the host can cancel an event', function () {
    $event = Event::factory()->create();

    $this->actingAs($event->host)
        ->from('/')
        ->delete("/events/{$event->id}")
        ->assertRedirect('/')
        ->assertSessionHas('status');

    expect($event->fresh()->cancelled_at)->not->toBeNull();
});

test('cancelling notifies invited, going, and waitlisted invitees, but not declined or already-cancelled ones', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    $invited = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invited->id]);
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);
    $waitlisted = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $waitlisted->id]);
    $declined = User::factory()->create();
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $declined->id]);
    $alreadyCancelled = User::factory()->create();
    EventInvitation::factory()->cancelled()->create(['event_id' => $event->id, 'user_id' => $alreadyCancelled->id]);

    $this->actingAs($event->host)->delete("/events/{$event->id}");

    Notification::assertSentTo($invited, EventCancelledNotification::class);
    Notification::assertSentTo($going, EventCancelledNotification::class);
    Notification::assertSentTo($waitlisted, EventCancelledNotification::class);
    Notification::assertNotSentTo($declined, EventCancelledNotification::class);
    Notification::assertNotSentTo($alreadyCancelled, EventCancelledNotification::class);
});
