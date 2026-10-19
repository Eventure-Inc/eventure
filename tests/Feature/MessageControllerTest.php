<?php

use App\Events\MessageSent;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot post a message', function () {
    $event = Event::factory()->create();

    $this->post("/events/{$event->id}/messages", ['body' => 'Hello'])->assertRedirect('/login');
});

test('a stranger cannot post a message', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->post("/events/{$event->id}/messages", ['body' => 'Hello'])
        ->assertForbidden();

    expect(Message::count())->toBe(0);
});

test('the host can post a message', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    $this->actingAs($host)
        ->from("/events/{$event->id}")
        ->post("/events/{$event->id}/messages", ['body' => 'Door will be unlocked.'])
        ->assertRedirect("/events/{$event->id}");

    expect(Message::first())
        ->body->toBe('Door will be unlocked.')
        ->user_id->toBe($host->id)
        ->type->toBe(Message::TYPE_USER);
});

test('posting a message broadcasts it live', function () {
    EventFacade::fake([MessageSent::class]);

    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    $this->actingAs($host)->post("/events/{$event->id}/messages", ['body' => 'Door will be unlocked.']);

    EventFacade::assertDispatched(MessageSent::class, function (MessageSent $broadcast) use ($event) {
        return $broadcast->message->event_id === $event->id
            && $broadcast->message->body === 'Door will be unlocked.';
    });
});

test('an invited (unanswered) user can post a message', function () {
    $invitation = EventInvitation::factory()->create();

    $this->actingAs($invitation->user)
        ->post("/events/{$invitation->event_id}/messages", ['body' => 'Can I bring a friend?'])
        ->assertRedirect();

    expect(Message::count())->toBe(1);
});

test('a going or waitlisted invitee can post a message', function () {
    $going = EventInvitation::factory()->going()->create();
    $waitlisted = EventInvitation::factory()->waitlisted(1)->create();

    $this->actingAs($going->user)->post("/events/{$going->event_id}/messages", ['body' => 'Going!']);
    $this->actingAs($waitlisted->user)->post("/events/{$waitlisted->event_id}/messages", ['body' => 'On the list!']);

    expect(Message::count())->toBe(2);
});

test('a declined or cancelled invitee cannot post a message', function () {
    $declined = EventInvitation::factory()->declined()->create();
    $cancelled = EventInvitation::factory()->cancelled()->create();

    $this->actingAs($declined->user)
        ->post("/events/{$declined->event_id}/messages", ['body' => 'Hello'])
        ->assertForbidden();

    $this->actingAs($cancelled->user)
        ->post("/events/{$cancelled->event_id}/messages", ['body' => 'Hello'])
        ->assertForbidden();

    expect(Message::count())->toBe(0);
});

test('chat is closed once the event has ended', function () {
    $invitation = EventInvitation::factory()->going()->create();
    $invitation->event->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHours(2)]);

    $this->actingAs($invitation->user)
        ->post("/events/{$invitation->event_id}/messages", ['body' => 'Hello'])
        ->assertForbidden();

    expect(Message::count())->toBe(0);
});

test('an empty message is rejected', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    $this->actingAs($host)
        ->from("/events/{$event->id}")
        ->post("/events/{$event->id}/messages", ['body' => ''])
        ->assertSessionHasErrors('body');

    expect(Message::count())->toBe(0);
});

// --- Falling back when the live connection is down ---

test('a message is still posted when the live broadcast fails', function () {
    Exceptions::fake();
    EventFacade::listen(MessageSent::class, fn () => throw new RuntimeException('Reverb is down'));

    $event = Event::factory()->create();

    $this->actingAs($event->host)
        ->from("/events/{$event->id}")
        ->post("/events/{$event->id}/messages", ['body' => 'Still here'])
        ->assertRedirect("/events/{$event->id}")
        ->assertSessionHasNoErrors();

    expect(Message::query()->where('event_id', $event->id)->value('body'))->toBe('Still here');

    Exceptions::assertReported(RuntimeException::class);
});

test('reloading only the messages picks up ones posted since the page loaded', function () {
    $event = Event::factory()->create();
    $guest = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $guest->id]);

    $this->actingAs($event->host)
        ->get("/events/{$event->id}")
        ->assertInertia(function (Assert $page) use ($event, $guest) {
            $page->has('messages', 0);

            Message::factory()->create(['event_id' => $event->id, 'user_id' => $guest->id]);

            $page->reloadOnly('messages', fn (Assert $reload) => $reload->has('messages', 1));
        });
});
