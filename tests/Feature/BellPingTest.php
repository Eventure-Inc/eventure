<?php

use App\Events\BellChanged;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\AttendeeLeftNotification;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Event as Events;

/**
 * Whether a BellChanged ping was sent to the given user.
 */
function bellPingedFor(User $user): bool
{
    return Events::dispatched(BellChanged::class, fn (BellChanged $ping) => $ping->userId === $user->id)->isNotEmpty();
}

test('the ping goes to the user\'s own private channel and is queued, not sent mid-request', function () {
    $ping = new BellChanged(5);

    expect($ping->broadcastOn()->name)->toBe('private-App.Models.User.5')
        ->and($ping)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($ping)->not->toBeInstanceOf(ShouldBroadcastNow::class);
});

test('being invited to an event pings the invitee', function () {
    $invitee = User::factory()->create();
    Events::fake([BellChanged::class]);

    EventInvitation::factory()->create(['user_id' => $invitee->id]);

    expect(bellPingedFor($invitee))->toBeTrue();
});

test('having an invitation revoked pings the invitee', function () {
    $invitee = User::factory()->create();
    $invitation = EventInvitation::factory()->create(['user_id' => $invitee->id]);
    Events::fake([BellChanged::class]);

    $invitation->delete();

    expect(bellPingedFor($invitee))->toBeTrue();
});

test('a connection request pings the person it was sent to, not the sender', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    Events::fake([BellChanged::class]);

    Connection::create(['user_1_id' => $sender->id, 'user_2_id' => $recipient->id, 'requested_by' => $sender->id]);

    expect(bellPingedFor($recipient))->toBeTrue()
        ->and(bellPingedFor($sender))->toBeFalse();
});

test('a chat message pings the host and active invitees, but not the author or someone who declined', function () {
    $event = Event::factory()->create();
    $author = User::factory()->create();
    $going = User::factory()->create();
    $declined = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $author->id]);
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $declined->id]);
    Events::fake([BellChanged::class]);

    Message::factory()->create(['event_id' => $event->id, 'user_id' => $author->id]);

    expect(bellPingedFor($event->host))->toBeTrue()
        ->and(bellPingedFor($going))->toBeTrue()
        ->and(bellPingedFor($author))->toBeFalse()
        ->and(bellPingedFor($declined))->toBeFalse();
});

test('a system message pings nobody', function () {
    $event = Event::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    Events::fake([BellChanged::class]);

    Message::factory()->system()->create(['event_id' => $event->id]);

    Events::assertNotDispatched(BellChanged::class);
});

test('cancelling an event pings its invitees, but editing it does not', function () {
    $event = Event::factory()->create();
    $invitee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);
    Events::fake([BellChanged::class]);

    $event->update(['name' => 'Renamed']);
    expect(bellPingedFor($invitee))->toBeFalse();

    $event->forceFill(['cancelled_at' => now()])->save();
    expect(bellPingedFor($invitee))->toBeTrue();
});

test('a stored activity notification pings its recipient', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    Events::fake([BellChanged::class]);

    $host->notify(new AttendeeLeftNotification($event, User::factory()->create()));

    expect(bellPingedFor($host))->toBeTrue();
});
