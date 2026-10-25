<?php

use App\Events\MessageSent;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The bodies of an event's system chat messages, oldest first.
 *
 * @return array<int, string>
 */
function systemMessagesFor(Event $event): array
{
    return Message::query()
        ->where('event_id', $event->id)
        ->where('type', Message::TYPE_SYSTEM)
        ->orderBy('id')
        ->pluck('body')
        ->all();
}

test('accepting with room announces in the chat that the attendee is going', function () {
    $event = Event::factory()->create();
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)->post("/events/{$event->id}/invitation/accept");

    $message = Message::query()->where('event_id', $event->id)->sole();

    expect($message->type)->toBe(Message::TYPE_SYSTEM)
        ->and($message->user_id)->toBeNull()
        ->and($message->body)->toBe('Grace L. is going.');
});

test('accepting twice only announces once', function () {
    $event = Event::factory()->create();
    $attendee = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($attendee)->post("/events/{$event->id}/invitation/accept");
    $this->actingAs($attendee)->post("/events/{$event->id}/invitation/accept");

    expect(systemMessagesFor($event))->toHaveCount(1);
});

test('joining the waitlist or declining is not posted to the chat', function () {
    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $waitlisted = EventInvitation::factory()->create(['event_id' => $event->id]);
    $declined = EventInvitation::factory()->create(['event_id' => $event->id]);

    $this->actingAs($waitlisted->user)->post("/events/{$event->id}/invitation/accept");
    $this->actingAs($declined->user)->post("/events/{$event->id}/invitation/decline");

    expect($waitlisted->refresh()->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($declined->refresh()->status)->toBe(EventInvitation::STATUS_DECLINED)
        ->and(systemMessagesFor($event))->toBe([]);
});

test('leaving a confirmed spot is announced, followed by the promoted waitlister', function () {
    $event = Event::factory()->withCapacity(1)->create();
    $leaver = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $leaver->id]);
    $next = User::factory()->create(['first_name' => 'Jason', 'last_name' => 'Ortiz']);
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $next->id]);

    $this->actingAs($leaver)->delete("/events/{$event->id}/invitation");

    expect(systemMessagesFor($event))->toBe(['Grace L. is no longer going.', 'Jason O. is going.']);
});

test('leaving twice only announces once', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $this->actingAs($invitation->user)->delete("/events/{$event->id}/invitation");
    $this->actingAs($invitation->user)->delete("/events/{$event->id}/invitation");

    expect(systemMessagesFor($event))->toHaveCount(1);
});

test('leaving the waitlist is not posted to the chat', function () {
    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $invitation = EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id]);

    $this->actingAs($invitation->user)->delete("/events/{$event->id}/invitation");

    expect($invitation->refresh()->status)->toBe(EventInvitation::STATUS_CANCELLED)
        ->and(systemMessagesFor($event))->toBe([]);
});

test('the host removing an attendee is announced the same way as leaving', function () {
    $event = Event::factory()->create();
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);

    $this->actingAs($event->host)->delete("/events/{$event->id}/invitations/{$attendee->id}");

    expect(systemMessagesFor($event))->toBe(['Grace L. is no longer going.']);
});

test('raising capacity announces each promoted waitlister', function () {
    $event = Event::factory()->withCapacity(1)->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $promoted = User::factory()->create(['first_name' => 'Jason', 'last_name' => 'Ortiz']);
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $promoted->id]);
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", [
        'name' => $event->name,
        'location' => $event->location,
        'starts_at' => $event->starts_at->setTimezone($event->host->timezone)->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->setTimezone($event->host->timezone)->format('Y-m-d\TH:i'),
        'capacity' => 2,
        'reminder_offset' => $event->reminder_offset,
    ])->assertSessionHasNoErrors();

    expect(systemMessagesFor($event))->toBe(['Jason O. is going.']);
});

test('a system message is broadcast live to the event chat', function () {
    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id]);

    EventFacade::fake([MessageSent::class]);

    $this->actingAs($invitation->user)->post("/events/{$event->id}/invitation/accept");

    EventFacade::assertDispatched(MessageSent::class, fn (MessageSent $broadcast) => $broadcast->message->event_id === $event->id
        && $broadcast->message->type === Message::TYPE_SYSTEM);
});

test('accepting still works when the live broadcast fails', function () {
    Exceptions::fake();
    EventFacade::listen(MessageSent::class, fn () => throw new RuntimeException('Reverb is down'));

    $event = Event::factory()->create();
    $invitation = EventInvitation::factory()->create(['event_id' => $event->id]);

    $this->actingAs($invitation->user)
        ->post("/events/{$event->id}/invitation/accept")
        ->assertSessionHas('status', "You're going.");

    expect($invitation->refresh()->status)->toBe(EventInvitation::STATUS_GOING)
        ->and(systemMessagesFor($event))->toHaveCount(1);

    Exceptions::assertReported(RuntimeException::class);
});

test('other invitees see the announcement in the chat, without it counting as unread', function () {
    $event = Event::factory()->create();
    $attendee = User::factory()->create(['first_name' => 'Grace', 'last_name' => 'LaBelle']);
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $attendee->id]);
    $otherInvitee = EventInvitation::factory()->create(['event_id' => $event->id])->user;

    $this->actingAs($attendee)->post("/events/{$event->id}/invitation/accept");

    expect(Event::unreadChatsFor($otherInvitee))->toBe([]);

    $this->actingAs($otherInvitee)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.type', Message::TYPE_SYSTEM)
            ->where('messages.0.body', 'Grace L. is going.')
            ->where('messages.0.userName', null));
});
