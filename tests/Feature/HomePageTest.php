<?php

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;

test('an authenticated, verified user sees the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->component('Home'));
});

test('an authenticated, unverified user is redirected to the verify email page', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect('/email/verify');
});

test('the home page lists only accepted connections for the invite picker', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create(['first_name' => 'Ellen']);
    $pending = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $user->id, 'user_2_id' => $friend->id]);
    Connection::factory()->create(['user_1_id' => $user->id, 'user_2_id' => $pending->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('inviteableConnections', 1)
            ->where('inviteableConnections.0.id', $friend->id)
            ->where('inviteableConnections.0.firstName', 'Ellen'));
});

test('the invite picker does not expose connection emails', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $user->id, 'user_2_id' => $friend->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->missing('inviteableConnections.0.email'));
});

test('upcoming events include ones you host, are going to, or are waitlisted for', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id]);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $waitlisted = EventInvitation::factory()->waitlisted(2)->create(['user_id' => $user->id])->event;

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingEvents', 3)
            ->where('upcomingEvents', fn ($events) => collect($events)->pluck('id')->sort()->values()->all()
                === collect([$hosted->id, $going->id, $waitlisted->id])->sort()->values()->all()));
});

test('upcoming events leave out declined, past, and cancelled events', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->declined()->create(['user_id' => $user->id]);
    Event::factory()->past()->create(['host_id' => $user->id]);
    Event::factory()->cancelled()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingEvents', 0));
});

test('unanswered invitations appear under awaiting your reply', function () {
    $user = User::factory()->create();
    $invitation = EventInvitation::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->has('awaitingReply', 1)
            ->where('awaitingReply.0.id', $invitation->event_id)
            ->has('upcomingEvents', 0));
});

test('event times are shown in the viewer timezone', function () {
    $user = User::factory()->create(['timezone' => 'America/Detroit']);
    Event::factory()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-01-16 00:00:00',
        'ends_at' => '2030-01-16 03:00:00',
    ]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('upcomingEvents.0.startsAt', 'Tue, Jan 15 · 7:00 pm'));
});

test('pastEvents and cancelledEvents are absent on a full visit, and only resolve on a partial reload', function () {
    $user = User::factory()->create();
    Event::factory()->past()->create(['host_id' => $user->id]);
    Event::factory()->cancelled()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->missing('pastEvents')
            ->missing('cancelledEvents')
            ->reloadOnly('pastEvents', fn (Assert $page) => $page
                ->has('pastEvents.data', 1)
                ->missing('cancelledEvents'))
            ->reloadOnly('cancelledEvents', fn (Assert $page) => $page
                ->has('cancelledEvents.data', 1)
                ->missing('pastEvents')));
});

test('past events include ones you host, are going to, or are waitlisted for', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->past()->create(['host_id' => $user->id]);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id, 'event_id' => Event::factory()->past()])->event;
    $waitlisted = EventInvitation::factory()->waitlisted(2)->create(['user_id' => $user->id, 'event_id' => Event::factory()->past()])->event;

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('pastEvents', fn (Assert $page) => $page
                ->has('pastEvents.data', 3)
                ->where('pastEvents.data', fn ($events) => collect($events)->pluck('id')->sort()->values()->all()
                    === collect([$hosted->id, $going->id, $waitlisted->id])->sort()->values()->all())));
});

test('past events leave out declined and unanswered invitations', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->declined()->create(['user_id' => $user->id, 'event_id' => Event::factory()->past()]);
    EventInvitation::factory()->create(['user_id' => $user->id, 'event_id' => Event::factory()->past()]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('pastEvents', fn (Assert $page) => $page->has('pastEvents.data', 0)));
});

test('an event that has not ended yet does not appear in past events', function () {
    $user = User::factory()->create();
    Event::factory()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('pastEvents', fn (Assert $page) => $page->has('pastEvents.data', 0)));
});

test('cancelled events include invited, going, and waitlisted viewers, but not declined ones', function () {
    $event = Event::factory()->cancelled()->create();
    $invited = EventInvitation::factory()->create(['event_id' => $event->id])->user;
    $going = EventInvitation::factory()->going()->create(['event_id' => $event->id])->user;
    $waitlisted = EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id])->user;
    $declined = EventInvitation::factory()->declined()->create(['event_id' => $event->id])->user;

    foreach ([$invited, $going, $waitlisted] as $shouldSee) {
        $this->actingAs($shouldSee)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('cancelledEvents', fn (Assert $page) => $page
                    ->has('cancelledEvents.data', 1)
                    ->where('cancelledEvents.data.0.id', $event->id)));
    }

    $this->actingAs($declined)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('cancelledEvents', fn (Assert $page) => $page->has('cancelledEvents.data', 0)));
});

test('an unanswered invitee of a cancelled event has the invited role', function () {
    $event = Event::factory()->cancelled()->create();
    $invited = EventInvitation::factory()->create(['event_id' => $event->id])->user;

    $this->actingAs($invited)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('cancelledEvents', fn (Assert $page) => $page
                ->where('cancelledEvents.data.0.role', 'invited')));
});

test('an event that is both past and cancelled appears only under cancelled events', function () {
    $user = User::factory()->create();
    $event = Event::factory()->past()->cancelled()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcomingEvents', 0)
            ->reloadOnly('pastEvents', fn (Assert $page) => $page->has('pastEvents.data', 0))
            ->reloadOnly('cancelledEvents', fn (Assert $page) => $page
                ->has('cancelledEvents.data', 1)
                ->where('cancelledEvents.data.0.id', $event->id)));
});

test('past events are paginated, and the past and cancelled page numbers are independent', function () {
    $user = User::factory()->create();
    Event::factory()->count(11)->past()->create(['host_id' => $user->id]);
    Event::factory()->count(3)->cancelled()->create(['host_id' => $user->id]);

    $this->actingAs($user)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('pastEvents', fn (Assert $page) => $page
                ->where('pastEvents.per_page', 10)
                ->where('pastEvents.total', 11)
                ->where('pastEvents.last_page', 2)
                ->where('pastEvents.current_page', 1)
                ->has('pastEvents.data', 10)));

    $pastPageTwo = $this->actingAs($user)->withHeaders([
        Header::PARTIAL_COMPONENT => 'Home',
        Header::PARTIAL_ONLY => 'pastEvents',
    ])->get('/?past_page=2');

    $pastPageTwo->assertInertia(fn (Assert $page) => $page
        ->where('pastEvents.current_page', 2)
        ->has('pastEvents.data', 1));

    $cancelledPageOne = $this->actingAs($user)->withHeaders([
        Header::PARTIAL_COMPONENT => 'Home',
        Header::PARTIAL_ONLY => 'cancelledEvents',
    ])->get('/?past_page=2');

    $cancelledPageOne->assertInertia(fn (Assert $page) => $page
        ->where('cancelledEvents.current_page', 1)
        ->has('cancelledEvents.data', 3));
});
