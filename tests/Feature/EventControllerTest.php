<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to the login page', function () {
    $this->post('/events', [])->assertRedirect('/login');
});

test('users with unverified email cannot create events', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post('/events', [])->assertRedirect(route('verification.notice'));

    expect(Event::count())->toBe(0);
});

test('a verified user can create an event and invite a connection', function () {
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $this->actingAs($host)
        ->from('/')
        ->post('/events', [
            'name' => 'Board game night',
            'location' => "Tyler's place",
            'starts_at' => now()->addWeek()->format('Y-m-d H:i'),
            'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d H:i'),
            'reminder_offset' => 60,
            'invitee_ids' => [$friend->id],
        ])
        ->assertRedirect(route('events.show', Event::first()))
        ->assertSessionHas('status');

    expect(Event::first()->invitees->first()->is($friend))->toBeTrue();
});

test('the place chosen from the location autocomplete is saved with the event', function () {
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $this->actingAs($host)
        ->post('/events', [
            'name' => 'Board game night',
            'location' => '2120 Kentucky Ave',
            'place_id' => 'ChIJE33pupCBI4gRdasOUgrLnMg',
            'formatted_address' => '2120 Kentucky Ave, Flint, MI 48506, USA',
            'starts_at' => now()->addWeek()->format('Y-m-d H:i'),
            'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d H:i'),
            'reminder_offset' => 60,
            'invitee_ids' => [$friend->id],
        ])
        ->assertSessionHasNoErrors();

    expect(Event::first())
        ->place_id->toBe('ChIJE33pupCBI4gRdasOUgrLnMg')
        ->formatted_address->toBe('2120 Kentucky Ave, Flint, MI 48506, USA');
});

test('invalid input is sent back with errors', function () {
    $host = User::factory()->create();

    $this->actingAs($host)
        ->from('/')
        ->post('/events', ['name' => ''])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['name', 'location', 'starts_at', 'ends_at', 'invitee_ids']);

    expect(Event::count())->toBe(0);
});

test('guests are sent to the login page when viewing an event', function () {
    $event = Event::factory()->create();

    $this->get("/events/{$event->id}")->assertRedirect('/login');
});

test('a stranger cannot view an event', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get("/events/{$event->id}")->assertForbidden();
});

test('the host can view their own event', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id, 'name' => 'Board game night']);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/Show')
            ->where('event.name', 'Board game night')
            ->where('event.isHost', true)
            ->where('event.canChat', true)
            ->where('event.canManage', true)
            ->where('invitation', null));
});

test('the host cannot manage an event once it has ended', function () {
    $host = User::factory()->create();
    $event = Event::factory()->past()->create(['host_id' => $host->id]);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canManage', false));
});

test('the host cannot manage a cancelled event', function () {
    $host = User::factory()->create();
    $event = Event::factory()->cancelled()->create(['host_id' => $host->id]);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canManage', false));
});

test('a non-host can never manage an event', function () {
    $invitation = EventInvitation::factory()->going()->create();

    $this->actingAs($invitation->user)
        ->get("/events/{$invitation->event_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canManage', false));
});

test('an invitee can view the event, with their own invitation included', function () {
    $invitation = EventInvitation::factory()->going()->create();

    $this->actingAs($invitation->user)
        ->get("/events/{$invitation->event_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.isHost', false)
            ->where('invitation.status', EventInvitation::STATUS_GOING));
});

test('an invitee can answer or leave an upcoming event', function () {
    $event = Event::factory()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $invited = EventInvitation::factory()->create(['event_id' => $event->id]);

    $this->actingAs($going->user)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitation.canWithdraw', true)
            ->where('invitation.canRespond', false));

    $this->actingAs($invited->user)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitation.canRespond', true)
            ->where('invitation.canWithdraw', false));
});

test('an invitee cannot answer or leave a cancelled or ended event', function (string $state) {
    $event = Event::factory()->{$state}()->create();
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id]);
    $invited = EventInvitation::factory()->create(['event_id' => $event->id]);

    $this->actingAs($going->user)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitation.canWithdraw', false));

    $this->actingAs($invited->user)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitation.canRespond', false));
})->with(['cancelled', 'past']);

test('a declined invitee can still view the event, but not chat', function () {
    $invitation = EventInvitation::factory()->declined()->create();

    $this->actingAs($invitation->user)
        ->get("/events/{$invitation->event_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canChat', false));
});

test('chat is read-only once the event has ended', function () {
    $invitation = EventInvitation::factory()->going()->create();
    $invitation->event->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHours(2)]);

    $this->actingAs($invitation->user)
        ->get("/events/{$invitation->event_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canChat', false));
});

test('chat is read-only once the event has been cancelled, even for the host', function () {
    $host = User::factory()->create();
    $event = Event::factory()->cancelled()->create(['host_id' => $host->id]);
    $invitation = EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canChat', false));

    $this->actingAs($invitation->user)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.canChat', false));
});

test('posting to a cancelled event\'s chat is forbidden', function () {
    $event = Event::factory()->cancelled()->create();
    $invitation = EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $this->actingAs($invitation->user)
        ->post("/events/{$event->id}/messages", ['body' => 'Hello?'])
        ->assertForbidden();
});

test('the event page includes its chat history', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    Message::factory()->create(['event_id' => $event->id, 'user_id' => $host->id, 'body' => 'Bring snacks!']);
    Message::factory()->system()->create(['event_id' => $event->id, 'body' => 'Grace is going.']);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages', 2)
            ->where('messages.0.body', 'Bring snacks!')
            ->where('messages.1.type', Message::TYPE_SYSTEM));
});

test('only the most recent 100 messages are shown, oldest first', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    foreach (range(1, 105) as $i) {
        Message::factory()->create([
            'event_id' => $event->id,
            'user_id' => $host->id,
            'body' => "Message {$i}",
            'created_at' => now()->addSeconds($i),
        ]);
    }

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages', 100)
            ->where('messages.0.body', 'Message 6')
            ->where('messages.99.body', 'Message 105'));
});

test('invitees and inviteableConnections are absent on a full visit, and only resolve on a partial reload', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);
    EventInvitation::factory()->going()->create(['event_id' => $event->id]);

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('events/Show')
            ->missing('invitees')
            ->missing('inviteableConnections')
            ->reloadOnly('invitees', fn (Assert $page) => $page->has('invitees', 1)));
});

test('the host sees the full invitee roster with statuses, and who else can still be invited', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    $waitlisted = EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id])->user;

    $inviteable = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $inviteable->id]);

    // A stranger with no connection to the host at all — should never appear.
    User::factory()->create();

    $this->actingAs($host)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('invitees', fn (Assert $page) => $page
                ->has('invitees', 2)
                ->where('invitees', fn ($invitees) => collect($invitees)->pluck('userId')->sort()->values()->all()
                    === collect([$going->id, $waitlisted->id])->sort()->values()->all()))
            ->reloadOnly('inviteableConnections', fn (Assert $page) => $page
                ->has('inviteableConnections', 1)
                ->where('inviteableConnections.0.id', $inviteable->id)));
});

test('a non-host invitee does not see the roster, even if explicitly requested', function () {
    $invitation = EventInvitation::factory()->going()->create();

    $this->actingAs($invitation->user)
        ->get("/events/{$invitation->event_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('invitees', fn (Assert $page) => $page->has('invitees', 0))
            ->reloadOnly('inviteableConnections', fn (Assert $page) => $page->has('inviteableConnections', 0)));
});

test('anyone who can view an event can load everyone going, beyond the six previewed', function () {
    $event = Event::factory()->create();
    EventInvitation::factory()->going()->count(8)->create(['event_id' => $event->id]);
    $declined = EventInvitation::factory()->declined()->create(['event_id' => $event->id]);
    $viewer = EventInvitation::factory()->create(['event_id' => $event->id])->user;

    $this->actingAs($viewer)
        ->get("/events/{$event->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->has('attendees', 6)
            ->missing('everyoneGoing')
            ->reloadOnly('everyoneGoing', fn (Assert $page) => $page
                ->has('everyoneGoing', 8)
                ->where('everyoneGoing', fn ($people) => ! collect($people)->pluck('id')->contains($declined->user_id))));
});

test('the event page includes its background once painted', function () {
    $event = Event::factory()->create(['background_image_path' => 'event-backgrounds/abc.png']);

    $this->actingAs($event->host)
        ->get("/events/{$event->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.backgroundUrl', Storage::disk('public')->url('event-backgrounds/abc.png'))
            ->where('event.locationType', Event::LOCATION_ADDRESS));
});
