<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use App\Notifications\EventInvitationRemovedNotification;
use App\Notifications\EventInvitationRevokedNotification;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Support\Facades\Notification;

// --- Inviting more people ---

test('guests are sent to the login page', function () {
    $event = Event::factory()->create();

    $this->post("/events/{$event->id}/invitations", ['invitee_ids' => [1]])->assertRedirect('/login');
});

test('only the host can invite more people', function () {
    $event = Event::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$outsider->id]])
        ->assertForbidden();
});

test('inviting more people does not work after the event has ended', function () {
    $event = Event::factory()->past()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $event->host_id, 'user_2_id' => $friend->id]);

    $this->actingAs($event->host)
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$friend->id]])
        ->assertForbidden();
});

test('inviting more people does not work on a cancelled event', function () {
    $event = Event::factory()->cancelled()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $event->host_id, 'user_2_id' => $friend->id]);

    $this->actingAs($event->host)
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$friend->id]])
        ->assertForbidden();
});

test('the host can invite additional connections', function () {
    Notification::fake();

    $event = Event::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $event->host_id, 'user_2_id' => $friend->id]);

    $this->actingAs($event->host)
        ->from('/')
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$friend->id]])
        ->assertRedirect('/')
        ->assertSessionHas('status');

    $invitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $friend->id)->first();

    expect($invitation)->not->toBeNull()
        ->and($invitation->status)->toBe(EventInvitation::STATUS_INVITED);

    Notification::assertSentTo($friend, EventInvitationNotification::class);
});

test('a host cannot invite someone they are not connected to', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($event->host)
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$stranger->id]])
        ->assertInvalid('invitee_ids');

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $stranger->id)->exists())->toBeFalse();
});

test('a host cannot invite someone already on the roster, in any status', function () {
    $event = Event::factory()->create();
    $alreadyDeclined = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $event->host_id, 'user_2_id' => $alreadyDeclined->id]);
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $alreadyDeclined->id]);

    Notification::fake();

    $this->actingAs($event->host)
        ->post("/events/{$event->id}/invitations", ['invitee_ids' => [$alreadyDeclined->id]])
        ->assertInvalid('invitee_ids');

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $alreadyDeclined->id)->count())->toBe(1);

    Notification::assertNothingSent();
});

// --- Revoking an unanswered invitation ---

test('guests are sent to the login page when removing an invitee', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();

    $this->delete("/events/{$event->id}/invitations/{$invitee->id}")->assertRedirect('/login');
});

test('only the host can revoke or remove an invitee', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->delete("/events/{$event->id}/invitations/{$invitee->id}")
        ->assertForbidden();
});

test('removing an invitee does not work after the event has ended or once cancelled', function () {
    $pastEvent = Event::factory()->past()->create();
    $pastInvitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $pastEvent->id, 'user_id' => $pastInvitee->id]);

    $this->actingAs($pastEvent->host)
        ->delete("/events/{$pastEvent->id}/invitations/{$pastInvitee->id}")
        ->assertForbidden();

    $cancelledEvent = Event::factory()->cancelled()->create();
    $cancelledInvitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $cancelledEvent->id, 'user_id' => $cancelledInvitee->id]);

    $this->actingAs($cancelledEvent->host)
        ->delete("/events/{$cancelledEvent->id}/invitations/{$cancelledInvitee->id}")
        ->assertForbidden();
});

test('targeting someone with no invitation to the event is not found', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}/invitations/{$stranger->id}")
        ->assertNotFound();
});

test('the host can revoke an unanswered invitation, and the revoked person loses view access', function () {
    Notification::fake();

    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($event->host)
        ->from('/')
        ->delete("/events/{$event->id}/invitations/{$invitee->id}")
        ->assertRedirect('/')
        ->assertSessionHas('status');

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $invitee->id)->exists())->toBeFalse();

    Notification::assertSentTo($invitee, EventInvitationRevokedNotification::class);

    $this->actingAs($invitee)
        ->get("/events/{$event->id}")
        ->assertForbidden();
});

test('revoking a declined or already-cancelled invitation is a no-op', function () {
    Notification::fake();

    $event = Event::factory()->create();
    $declined = User::factory()->create();
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $declined->id]);

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}/invitations/{$declined->id}")
        ->assertRedirect();

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $declined->id)->first()->status)
        ->toBe(EventInvitation::STATUS_DECLINED);

    Notification::assertNothingSent();
});

// --- Removing an already-confirmed or waitlisted invitee ---

test('the host can remove a going invitee, promoting the next waitlisted person', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);

    $first = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $first->id]);
    $second = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $second->id]);

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}/invitations/{$going->id}")
        ->assertRedirect();

    $goingInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $going->id)->first();
    $firstInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $first->id)->first();
    $secondInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $second->id)->first();

    expect($goingInvitation->status)->toBe(EventInvitation::STATUS_CANCELLED)
        ->and($firstInvitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($secondInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($secondInvitation->position)->toBe(1);

    Notification::assertSentTo($going, EventInvitationRemovedNotification::class);
    Notification::assertSentTo($first, WaitlistPromotedNotification::class);
    Notification::assertNotSentTo($second, WaitlistPromotedNotification::class);
});

test('the host can remove a waitlisted invitee, closing the gap without promoting anyone', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $leaving = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $leaving->id]);
    $behind = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $behind->id]);

    $this->actingAs($event->host)
        ->delete("/events/{$event->id}/invitations/{$leaving->id}")
        ->assertRedirect();

    $behindInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $behind->id)->first();

    expect($behindInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($behindInvitation->position)->toBe(1);

    Notification::assertSentTo($leaving, EventInvitationRemovedNotification::class);
    Notification::assertNothingSentTo($behind);
});
