<?php

use App\Actions\Events\CreateEvent;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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

test('a host can upload a cover photo for a new event', function () {
    Notification::fake();
    Storage::fake('public');

    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $this->actingAs($host)->post(route('events.store'), eventInput([
        'invitee_ids' => [$friend->id],
        'cover_image' => UploadedFile::fake()->create('party.jpg', 100, 'image/jpeg'),
        'cover_preset' => 'sports',
    ]))->assertSessionHasNoErrors();

    $event = Event::sole();

    Storage::disk('public')->assertExists($event->cover_image_path);
    expect($event->coverUrl())->toBe(Storage::disk('public')->url($event->cover_image_path))
        ->and($event->cover_preset)->toBeNull();
});

test('a host can choose a preset cover for a new event', function () {
    Notification::fake();

    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $event = app(CreateEvent::class)->create($host, eventInput([
        'invitee_ids' => [$friend->id],
        'cover_preset' => 'sports',
    ]));

    expect($event->coverUrl())->toEndWith('/images/event-covers/sports.jpg');
});

test('an event without a chosen cover gets the default picture', function () {
    Notification::fake();

    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $event = app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$friend->id]]));

    expect($event->coverUrl())->toEndWith('/images/event-covers/'.Event::DEFAULT_COVER_PRESET.'.jpg');
});

test('a cover must be a real image or a known preset', function (array $coverInput, string $errorField) {
    Notification::fake();
    Storage::fake('public');

    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $this->actingAs($host)->post(route('events.store'), eventInput([
        'invitee_ids' => [$friend->id],
        ...$coverInput,
    ]))->assertSessionHasErrors($errorField);

    expect(Event::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'a non-image upload' => fn () => [['cover_image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')], 'cover_image'],
    'an svg upload' => fn () => [['cover_image' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')], 'cover_image'],
    'an oversized upload' => fn () => [['cover_image' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')], 'cover_image'],
    'an unknown preset' => fn () => [['cover_preset' => 'nope'], 'cover_preset'],
]);
