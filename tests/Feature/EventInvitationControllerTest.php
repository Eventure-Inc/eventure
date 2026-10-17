<?php

use App\Actions\Events\AcceptEventInvitation;
use App\Actions\Events\DeclineEventInvitation;
use App\Actions\Events\LeaveEvent;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\AttendeeLeftNotification;
use App\Notifications\RsvpChangedNotification;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Support\Facades\Notification;

test('guests are sent to the login page', function () {
    $event = Event::factory()->create();

    $this->post("/events/{$event->id}/invitation/accept")->assertRedirect('/login');
});

test('leaving an event notifies the host in their bell', function () {
    $event = Event::factory()->create();
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)->delete("/events/{$event->id}/invitation");

    $notification = $event->host->unreadNotifications()->sole();

    expect($notification->type)->toBe(AttendeeLeftNotification::class)
        ->and($notification->data['eventId'])->toBe($event->id)
        ->and($notification->data['message'])->toBe("Grace LaBelle left {$event->name}");
});

test('leaving twice only notifies the host once', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    app(LeaveEvent::class)->leave($invitation);
    app(LeaveEvent::class)->leave($invitation);

    expect($event->host->unreadNotifications()->count())->toBe(1);
});

test('accepting an invitation tells the host the attendee is going', function () {
    $event = Event::factory()->create(['name' => 'Board game night']);
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertSessionHas('status', "You're going.");

    $notification = $event->host->unreadNotifications()->sole();

    expect($notification->type)->toBe(RsvpChangedNotification::class)
        ->and($notification->data['eventId'])->toBe($event->id)
        ->and($notification->data['message'])->toBe('Grace LaBelle is going to Board game night');
});

test('accepting a full event tells the host and the attendee about the waitlist', function () {
    $event = Event::factory()->withCapacity(1)->create(['name' => 'Board game night']);
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertSessionHas('status', "This event is full, so you're on the waitlist.");

    expect($event->host->unreadNotifications()->sole()->data['message'])
        ->toBe('Grace LaBelle joined the waitlist for Board game night');
});

test('declining an invitation tells the host', function () {
    $event = Event::factory()->create(['name' => 'Board game night']);
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)->post("/events/{$event->id}/invitation/decline");

    expect($event->host->unreadNotifications()->sole()->data['message'])
        ->toBe('Grace LaBelle declined to join "Board game night"');
});

test('accepting twice only notifies the host once', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id]);

    app(AcceptEventInvitation::class)->accept($invitation);
    app(AcceptEventInvitation::class)->accept($invitation);

    expect($event->host->unreadNotifications()->count())->toBe(1);
});

test('declining twice only notifies the host once', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id]);

    app(DeclineEventInvitation::class)->decline($invitation);
    app(DeclineEventInvitation::class)->decline($invitation);

    expect($event->host->unreadNotifications()->count())->toBe(1);
});

test('accepting then declining in another tab leaves the first answer and one notification', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id]);

    app(AcceptEventInvitation::class)->accept($invitation);
    app(DeclineEventInvitation::class)->decline($invitation);

    expect($invitation->fresh()->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($event->host->unreadNotifications()->count())->toBe(1);
});

test('a user cannot respond to someone else\'s invitation', function () {
    $event = Event::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id]);
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertNotFound();
});

test('accepting with room available confirms a spot', function () {
    $event = Event::factory()->withCapacity(5)->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->from('/')
        ->post("/events/{$event->id}/invitation/accept")
        ->assertRedirect('/')
        ->assertSessionHas('status');

    $invitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $invitee->id)->first();

    expect($invitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($invitation->position)->toBeNull()
        ->and($invitation->responded_at)->not->toBeNull();
});

test('accepting a full event joins the waitlist, strictly in order', function () {
    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id]);

    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)->post("/events/{$event->id}/invitation/accept");

    $invitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $invitee->id)->first();

    expect($invitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($invitation->position)->toBe(2);
});

test('declining an invitation marks it declined', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->from('/')
        ->post("/events/{$event->id}/invitation/decline")
        ->assertRedirect('/')
        ->assertSessionHas('status');

    $invitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $invitee->id)->first();

    expect($invitation->status)->toBe(EventInvitation::STATUS_DECLINED);
});

test('an invitation cannot be answered twice', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->post("/events/{$event->id}/invitation/decline")
        ->assertForbidden();
});

test('an invitation cannot be answered after the event has ended', function () {
    $event = Event::factory()->past()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertForbidden();
});

test('an invitation to a cancelled event cannot be answered', function () {
    $event = Event::factory()->cancelled()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertForbidden();
});

test('guests are sent to the login page when leaving an event', function () {
    $event = Event::factory()->create();

    $this->delete("/events/{$event->id}/invitation")->assertRedirect('/login');
});

test('a user cannot withdraw someone else\'s invitation', function () {
    $event = Event::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->delete("/events/{$event->id}/invitation")
        ->assertNotFound();
});

test('withdrawing a confirmed spot promotes the next waitlisted invitee and closes the gap', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    $leaving = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $leaving->id]);

    $first = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $first->id]);
    $second = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $second->id]);

    $this->actingAs($leaving)
        ->from('/')
        ->delete("/events/{$event->id}/invitation")
        ->assertRedirect('/')
        ->assertSessionHas('status');

    $leavingInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $leaving->id)->first();
    $firstInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $first->id)->first();
    $secondInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $second->id)->first();

    expect($leavingInvitation->status)->toBe(EventInvitation::STATUS_CANCELLED)
        ->and($leavingInvitation->position)->toBeNull()
        ->and($firstInvitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($firstInvitation->position)->toBeNull()
        ->and($secondInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($secondInvitation->position)->toBe(1);

    Notification::assertSentTo($first, WaitlistPromotedNotification::class);
    Notification::assertNotSentTo($second, WaitlistPromotedNotification::class);
});

test('withdrawing a confirmed spot with no waitlist just cancels it', function () {
    $event = Event::factory()->create();
    $leaving = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $leaving->id]);

    $this->actingAs($leaving)->delete("/events/{$event->id}/invitation");

    $invitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $leaving->id)->first();

    expect($invitation->status)->toBe(EventInvitation::STATUS_CANCELLED);
});

test('withdrawing from the waitlist closes the gap without promoting anyone', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $ahead = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $ahead->id]);
    $leaving = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $leaving->id]);
    $behind = User::factory()->create();
    EventInvitation::factory()->waitlisted(3)->create(['event_id' => $event->id, 'user_id' => $behind->id]);

    $this->actingAs($leaving)->delete("/events/{$event->id}/invitation");

    $leavingInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $leaving->id)->first();
    $aheadInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $ahead->id)->first();
    $behindInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $behind->id)->first();

    expect($leavingInvitation->status)->toBe(EventInvitation::STATUS_CANCELLED)
        ->and($aheadInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($aheadInvitation->position)->toBe(1)
        ->and($behindInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($behindInvitation->position)->toBe(2);

    Notification::assertNotSentTo([$ahead, $behind], WaitlistPromotedNotification::class);
    Notification::assertSentTo($event->host, AttendeeLeftNotification::class);
});

test('an unanswered invitation cannot be withdrawn', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->delete("/events/{$event->id}/invitation")
        ->assertForbidden();
});

test('an already-cancelled invitation cannot be withdrawn again', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->cancelled()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->delete("/events/{$event->id}/invitation")
        ->assertForbidden();
});

test('a spot cannot be withdrawn after the event has ended', function () {
    $event = Event::factory()->past()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->delete("/events/{$event->id}/invitation")
        ->assertForbidden();
});

test('a spot cannot be withdrawn from a cancelled event', function () {
    $event = Event::factory()->cancelled()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($invitee)
        ->delete("/events/{$event->id}/invitation")
        ->assertForbidden();
});

test('accepting twice does not move you onto the waitlist', function () {
    $event = Event::factory()->withCapacity(2)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $invitee = User::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(AcceptEventInvitation::class)->accept($invitation);
    app(AcceptEventInvitation::class)->accept($invitation);

    expect($invitation->fresh()->status)->toBe(EventInvitation::STATUS_GOING);
});
