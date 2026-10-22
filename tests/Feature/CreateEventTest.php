<?php

use App\Actions\Events\CreateEvent;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function eventInput(array $overrides = []): array
{
    return [
        'name' => 'Board game night',
        'location' => "Tyler's place",
        'starts_at' => now()->addWeek()->format('Y-m-d H:i'),
        'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d H:i'),
        'reminder_offset' => 60,
        ...$overrides,
    ];
}

test('a host can create an event and invite their connections', function () {
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $event = app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$friend->id]]));

    expect($event->host->is($host))->toBeTrue()
        ->and($event->invitees->first()->is($friend))->toBeTrue()
        ->and($event->invitations->first()->status)->toBe(EventInvitation::STATUS_INVITED);
});

test('inviting connections notifies each of them', function () {
    Notification::fake();

    $host = User::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $first->id]);
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $second->id]);

    app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$first->id, $second->id]]));

    Notification::assertSentTo($first, EventInvitationNotification::class);
    Notification::assertSentTo($second, EventInvitationNotification::class);
});

test('an event cannot be created without inviting anyone', function (array $inviteeInput) {
    Notification::fake();

    $host = User::factory()->create();

    expect(fn () => app(CreateEvent::class)->create($host, eventInput($inviteeInput)))
        ->toThrow(ValidationException::class, 'Invite at least one connection.');

    expect(Event::count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'no invitee list at all' => [[]],
    'an empty invitee list' => [['invitee_ids' => []]],
]);

test('a host cannot invite someone they are not connected to', function () {
    $host = User::factory()->create();
    $stranger = User::factory()->create();

    expect(fn () => app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$stranger->id]])))
        ->toThrow(ValidationException::class);

    expect(Event::count())->toBe(0);
});

test('a host cannot invite someone whose connection request is still pending', function () {
    $host = User::factory()->create();
    $pending = User::factory()->create();
    Connection::factory()->create(['user_1_id' => $host->id, 'user_2_id' => $pending->id]);

    expect(fn () => app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$pending->id]])))
        ->toThrow(ValidationException::class);
});

test('an event must end after it starts', function () {
    $host = User::factory()->create();

    expect(fn () => app(CreateEvent::class)->create($host, eventInput([
        'ends_at' => now()->addWeek()->subHour()->format('Y-m-d H:i'),
    ])))->toThrow(ValidationException::class);
});

test('start and end times are read in the host timezone and stored in UTC', function () {
    $host = User::factory()->create(['timezone' => 'America/Detroit']);
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $event = app(CreateEvent::class)->create($host, eventInput([
        'starts_at' => '2027-01-15 19:00',
        'ends_at' => '2027-01-15 22:00',
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->fresh()->starts_at->format('Y-m-d H:i'))->toBe('2027-01-16 00:00');
});
