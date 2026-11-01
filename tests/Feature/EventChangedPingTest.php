<?php

use App\Events\EventChanged;
use App\Models\Event;
use App\Models\EventInvitation;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Event as Events;

/**
 * Whether an EventChanged ping was sent for the given event.
 */
function eventPagePinged(Event $event): bool
{
    return Events::dispatched(EventChanged::class, fn (EventChanged $ping) => $ping->eventId === $event->id)->isNotEmpty();
}

test('the ping goes to the event\'s private channel and is queued, not sent mid-request', function () {
    $ping = new EventChanged(7);

    expect($ping->broadcastOn()->name)->toBe('private-event.7')
        ->and($ping->broadcastWith())->toBe([])
        ->and($ping)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($ping)->not->toBeInstanceOf(ShouldBroadcastNow::class);
});

test('editing an event\'s details pings its page', function () {
    $event = Event::factory()->create(['location' => 'Old location']);
    Events::fake([EventChanged::class]);

    $event->update(['location' => 'New location']);

    expect(eventPagePinged($event))->toBeTrue();
});

test('saving an event with no actual changes does not ping its page', function () {
    $event = Event::factory()->create();
    Events::fake([EventChanged::class]);

    $event->update(['name' => $event->name]);

    expect(eventPagePinged($event))->toBeFalse();
});

test('cancelling an event pings its page', function () {
    $event = Event::factory()->create();
    Events::fake([EventChanged::class]);

    $this->actingAs($event->host)->delete("/events/{$event->id}");

    expect(eventPagePinged($event))->toBeTrue();
});

test('an invitee accepting pings the event\'s page', function () {
    $invitation = EventInvitation::factory()->create();
    Events::fake([EventChanged::class]);

    $this->actingAs($invitation->user)->post("/events/{$invitation->event_id}/invitation/accept");

    expect(eventPagePinged($invitation->event))->toBeTrue();
});

test('the host removing an invitee pings the event\'s page', function () {
    $invitation = EventInvitation::factory()->going()->create();
    Events::fake([EventChanged::class]);

    $this->actingAs($invitation->event->host)
        ->delete("/events/{$invitation->event_id}/invitations/{$invitation->user_id}");

    expect(eventPagePinged($invitation->event))->toBeTrue();
});
