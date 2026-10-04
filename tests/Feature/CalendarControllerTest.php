<?php

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;

function rangeQuery(string $start, string $end): string
{
    return '/calendar/events?'.http_build_query(['start' => $start, 'end' => $end]);
}

test('guests are sent to the login page', function () {
    $this->get(rangeQuery('2030-01-01', '2030-02-01'))->assertRedirect('/login');
});

test('the calendar lists events the user is hosting, going to, waitlisted for, or invited to', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id, 'starts_at' => '2030-01-10 18:00:00', 'ends_at' => '2030-01-10 20:00:00']);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $waitlisted = EventInvitation::factory()->waitlisted(2)->create(['user_id' => $user->id])->event;
    $invited = EventInvitation::factory()->create(['user_id' => $user->id])->event;

    foreach ([$going, $waitlisted, $invited] as $event) {
        $event->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);
    }

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    $response->assertOk();
    $ids = collect($response->json())->pluck('id')->map(fn (string $id) => (int) $id)->sort()->values()->all();
    expect($ids)->toBe(collect([$hosted->id, $going->id, $waitlisted->id, $invited->id])->sort()->values()->all());
});

test('declined and cancelled invitations are excluded', function () {
    $user = User::factory()->create();
    EventInvitation::factory()->declined()->create(['user_id' => $user->id])
        ->event->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);
    EventInvitation::factory()->cancelled()->create(['user_id' => $user->id])
        ->event->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    expect($response->json())->toBe([]);
});

test('a cancelled event is excluded even if the user is hosting it', function () {
    $user = User::factory()->create();
    Event::factory()->cancelled()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-01-15 18:00:00',
        'ends_at' => '2030-01-15 20:00:00',
    ]);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    expect($response->json())->toBe([]);
});

test('events entirely outside the requested range are excluded', function () {
    $user = User::factory()->create();
    Event::factory()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-03-01 18:00:00',
        'ends_at' => '2030-03-01 20:00:00',
    ]);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    expect($response->json())->toBe([]);
});

test('events that merely overlap the edge of the range are included', function () {
    $user = User::factory()->create();
    $event = Event::factory()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-01-31 23:00:00',
        'ends_at' => '2030-02-01 01:00:00',
    ]);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    expect(collect($response->json())->pluck('id')->all())->toBe([(string) $event->id]);
});

test('each event reports the viewer\'s role', function () {
    $user = User::factory()->create();
    $hosted = Event::factory()->create(['host_id' => $user->id, 'starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);
    $going = EventInvitation::factory()->going()->create(['user_id' => $user->id])->event;
    $going->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);
    $waitlisted = EventInvitation::factory()->waitlisted(3)->create(['user_id' => $user->id])->event;
    $waitlisted->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);
    $invited = EventInvitation::factory()->create(['user_id' => $user->id])->event;
    $invited->update(['starts_at' => '2030-01-15 18:00:00', 'ends_at' => '2030-01-15 20:00:00']);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    $byId = collect($response->json())->keyBy('id');

    expect($byId[$hosted->id]['extendedProps']['role'])->toBe('hosting')
        ->and($byId[$hosted->id]['className'])->toBe('fc-role-hosting')
        ->and($byId[$going->id]['extendedProps']['role'])->toBe('going')
        ->and($byId[$waitlisted->id]['extendedProps']['role'])->toBe('waitlisted')
        ->and($byId[$waitlisted->id]['extendedProps']['waitlistPosition'])->toBe(3)
        ->and($byId[$invited->id]['extendedProps']['role'])->toBe('invited');
});

test('event times are shown in the viewer timezone', function () {
    $user = User::factory()->create(['timezone' => 'America/Detroit']);
    $event = Event::factory()->create([
        'host_id' => $user->id,
        'starts_at' => '2030-01-16 00:00:00',
        'ends_at' => '2030-01-16 03:00:00',
    ]);

    $response = $this->actingAs($user)->get(rangeQuery('2030-01-01', '2030-02-01'));

    $json = collect($response->json())->keyBy('id')[$event->id];

    expect($json['start'])->toStartWith('2030-01-15T19:00:00');
});
