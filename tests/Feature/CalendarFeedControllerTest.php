<?php

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;

test('an invalid token is not found', function () {
    $this->get('/calendar/feed/not-a-real-token.ics')->assertNotFound();
});

test('a guest can fetch a valid feed, no session required', function () {
    $user = User::factory()->create();

    $this->get("/calendar/feed/{$user->calendar_feed_token}.ics")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
});

test('the feed includes events the user is hosting, going to, or waitlisted for', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id, 'name' => 'Hosted Thing']);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $going->update(['name' => 'Going Thing']);
    $waitlisted = EventInvitation::factory()->waitlisted(1)->create(['user_id' => $user->id])->event;
    $waitlisted->update(['name' => 'Waitlisted Thing']);

    $body = $this->get("/calendar/feed/{$user->calendar_feed_token}.ics")->getContent();

    expect($body)->toContain('BEGIN:VEVENT')
        ->toContain('Hosted Thing')
        ->toContain('Going Thing')
        ->toContain('Waitlisted Thing');
});

test('the feed excludes declined, unanswered, and cancelled-event invitations', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->declined()->create(['user_id' => $user->id])
        ->event->update(['name' => 'Declined Thing']);
    EventInvitation::factory()->create(['user_id' => $user->id])
        ->event->update(['name' => 'Unanswered Thing']);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $going->update(['name' => 'Cancelled Event Thing']);
    $going->update(['cancelled_at' => now()]);

    $body = $this->get("/calendar/feed/{$user->calendar_feed_token}.ics")->getContent();

    expect($body)->not->toContain('Declined Thing')
        ->not->toContain('Unanswered Thing')
        ->not->toContain('Cancelled Event Thing');
});
