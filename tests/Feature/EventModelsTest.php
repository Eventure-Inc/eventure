<?php

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;

test('new invitations default to invited and record when they were sent', function () {
    $invitation = EventInvitation::factory()->create();

    expect($invitation->status)->toBe(EventInvitation::STATUS_INVITED)
        ->and($invitation->invited_at)->not->toBeNull();
});

test('an invitation can be updated even though the table has no id column', function () {
    $invitation = EventInvitation::factory()->create();

    $invitation->update(['status' => EventInvitation::STATUS_GOING]);

    expect($invitation->fresh()->status)->toBe(EventInvitation::STATUS_GOING);
});

test('updating one invitation leaves the other invitations to the same event alone', function () {
    $event = Event::factory()->create();
    $first = EventInvitation::factory()->create(['event_id' => $event->id]);
    $second = EventInvitation::factory()->create(['event_id' => $event->id]);

    $first->update(['status' => EventInvitation::STATUS_DECLINED]);

    expect($second->fresh()->status)->toBe(EventInvitation::STATUS_INVITED);
});

test('an invitation can be deleted', function () {
    $invitation = EventInvitation::factory()->create();

    $invitation->delete();

    expect(EventInvitation::count())->toBe(0);
});

test('an event knows its host, invitations, invitees, and messages', function () {
    $host = User::factory()->create();
    $guest = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $guest->id]);
    Message::factory()->create(['event_id' => $event->id]);

    expect($event->host->is($host))->toBeTrue()
        ->and($event->invitations)->toHaveCount(1)
        ->and($event->invitees->first()->is($guest))->toBeTrue()
        ->and($event->invitees->first()->pivot->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($event->messages)->toHaveCount(1);
});

test('a user knows the events they host and the events they are invited to', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id]);
    $invitedTo = Event::factory()->create();
    EventInvitation::factory()->create(['event_id' => $invitedTo->id, 'user_id' => $user->id]);

    expect($user->hostedEvents->first()->is($hosted))->toBeTrue()
        ->and($user->invitedEvents->first()->is($invitedTo))->toBeTrue()
        ->and($user->eventInvitations)->toHaveCount(1);
});

test('event dates are cast to date objects', function () {
    $event = Event::factory()->create();

    expect($event->fresh()->starts_at)->toBeInstanceOf(DateTimeInterface::class)
        ->and($event->ends_at->isAfter($event->starts_at))->toBeTrue();
});

test('messages are saved without an updated_at column', function () {
    $message = Message::factory()->create();

    expect($message->fresh()->created_at)->not->toBeNull();
});

test('system messages have no author', function () {
    $message = Message::factory()->system()->create();

    expect($message->isSystem())->toBeTrue()
        ->and($message->user)->toBeNull();
});

test('toChatArray serializes a message the same way for the page load and the broadcast payload', function () {
    $user = User::factory()->create(['first_name' => 'Jason', 'last_name' => 'Rogers']);
    $message = Message::factory()->create([
        'user_id' => $user->id,
        'body' => 'Hello!',
        'type' => Message::TYPE_USER,
    ]);

    expect($message->toChatArray())->toBe([
        'id' => $message->id,
        'type' => Message::TYPE_USER,
        'body' => 'Hello!',
        'createdAt' => $message->created_at->toIso8601String(),
        'userId' => $user->id,
        'userName' => 'Jason R.',
    ]);
});

test('toChatArray has a null userName for a system message', function () {
    $message = Message::factory()->system()->create();

    expect($message->toChatArray()['userName'])->toBeNull();
});
