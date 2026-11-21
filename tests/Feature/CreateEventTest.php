<?php

use App\Actions\Events\CoverImageRules;
use App\Actions\Events\CreateEvent;
use App\Jobs\GenerateEventBackground;
use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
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

/**
 * A host with one accepted connection, ready to invite.
 *
 * @return array{0: User, 1: User}
 */
function hostWithFriend(): array
{
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    return [$host, $friend];
}

test('a custom place name is saved exactly as typed, with nothing mappable', function () {
    [$host, $friend] = hostWithFriend();

    $event = app(CreateEvent::class)->create($host, eventInput([
        'location' => "Tyler's House",
        'location_type' => Event::LOCATION_CUSTOM,
        'place_id' => 'ChIJsneaked-in',
        'formatted_address' => '401 Mill St, Flint, MI 48502',
        'latitude' => 43.01,
        'longitude' => -83.69,
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->fresh())
        ->location->toBe("Tyler's House")
        ->location_type->toBe(Event::LOCATION_CUSTOM)
        ->place_id->toBeNull()
        ->formatted_address->toBeNull()
        ->latitude->toBeNull()
        ->longitude->toBeNull();
});

test('a venue picked in the AI planner keeps its place, address and coordinates', function () {
    [$host, $friend] = hostWithFriend();

    $event = app(CreateEvent::class)->create($host, eventInput([
        'location' => 'Riverbank Park',
        'location_type' => Event::LOCATION_GOOGLE_PLACE,
        'place_id' => 'ChIJriverbank',
        'formatted_address' => '500 Saginaw St, Flint, MI 48502, USA',
        'latitude' => 43.0175,
        'longitude' => -83.6893,
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->fresh())
        ->location_type->toBe(Event::LOCATION_GOOGLE_PLACE)
        ->place_id->toBe('ChIJriverbank')
        ->formatted_address->toBe('500 Saginaw St, Flint, MI 48502, USA')
        ->and((float) $event->fresh()->latitude)->toBe(43.0175);
});

test('events created without a location type are treated as addresses', function () {
    [$host, $friend] = hostWithFriend();

    $event = app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$friend->id]]));

    expect($event->fresh()->location_type)->toBe(Event::LOCATION_ADDRESS);
});

test('a Google venue without a place id falls back to a plain address', function () {
    [$host, $friend] = hostWithFriend();

    $event = app(CreateEvent::class)->create($host, eventInput([
        'location_type' => Event::LOCATION_GOOGLE_PLACE,
        'latitude' => 43.0,
        'longitude' => -83.0,
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->fresh())
        ->location_type->toBe(Event::LOCATION_ADDRESS)
        ->latitude->toBeNull();
});

test('an unknown location type is rejected', function () {
    [$host, $friend] = hostWithFriend();

    expect(fn () => app(CreateEvent::class)->create($host, eventInput([
        'location_type' => 'secret_lair',
        'invitee_ids' => [$friend->id],
    ])))->toThrow(ValidationException::class);
});

test('a cover the AI planner generated for the host becomes the event cover', function () {
    Storage::fake('public');
    [$host, $friend] = hostWithFriend();
    $draft = '0b6a3a8e-2c1f-4c2e-9d55-3f0d3c2b1a10.png';
    Storage::disk('public')->put(Event::AI_COVER_DRAFTS_DIRECTORY."/{$host->id}/{$draft}", 'image-bytes');

    $event = app(CreateEvent::class)->create($host, eventInput([
        'ai_cover' => $draft,
        'cover_preset' => 'party',
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->cover_image_path)->toBe("event-covers/{$draft}")
        ->and($event->cover_preset)->toBeNull();
    Storage::disk('public')->assertExists("event-covers/{$draft}");
    Storage::disk('public')->assertMissing(Event::AI_COVER_DRAFTS_DIRECTORY."/{$host->id}/{$draft}");
});

test('a host cannot claim another host\'s AI cover draft', function () {
    Storage::fake('public');
    [$host, $friend] = hostWithFriend();
    $otherHost = User::factory()->create();
    $draft = '0b6a3a8e-2c1f-4c2e-9d55-3f0d3c2b1a10.png';
    Storage::disk('public')->put(Event::AI_COVER_DRAFTS_DIRECTORY."/{$otherHost->id}/{$draft}", 'image-bytes');

    $event = app(CreateEvent::class)->create($host, eventInput([
        'ai_cover' => $draft,
        'cover_preset' => 'party',
        'invitee_ids' => [$friend->id],
    ]));

    expect($event->cover_image_path)->toBeNull()
        ->and($event->cover_preset)->toBe('party');
    Storage::disk('public')->assertExists(Event::AI_COVER_DRAFTS_DIRECTORY."/{$otherHost->id}/{$draft}");
});

test('an AI cover name that tries to leave the drafts folder is rejected', function () {
    [$host, $friend] = hostWithFriend();

    expect(fn () => app(CreateEvent::class)->create($host, eventInput([
        'ai_cover' => '../../../.env',
        'invitee_ids' => [$friend->id],
    ])))->toThrow(ValidationException::class);
});

test('a manual event does not ask for an AI background unless the host chose one', function () {
    Bus::fake();
    [$host, $friend] = hostWithFriend();

    app(CreateEvent::class)->create($host, eventInput(['invitee_ids' => [$friend->id]]));

    Bus::assertNotDispatchedAfterResponse(GenerateEventBackground::class);
});

test('a photo PHP rejected for its size gets an accurate error, and nothing is saved', function () {
    Notification::fake();
    Storage::fake('public');
    [$host, $friend] = hostWithFriend();

    // How PHP hands over a file larger than upload_max_filesize: no
    // contents, and error code UPLOAD_ERR_INI_SIZE.
    $tooLarge = new UploadedFile(sys_get_temp_dir().'/missing-upload', 'desktop-photo.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($host)
        ->from(route('home'))
        ->post(route('events.store'), eventInput(['invitee_ids' => [$friend->id], 'cover_image' => $tooLarge]))
        ->assertRedirect(route('home'))
        ->assertSessionHasErrors(['cover_image' => __('This photo couldn\'t be uploaded. It may be larger than :limit; try a smaller one.', [
            'limit' => (app(CoverImageRules::class)->maxKilobytes() / 1024).' MB',
        ])]);

    expect(Event::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('the cover size limit never promises more than PHP can receive', function () {
    $maxKilobytes = app(CoverImageRules::class)->maxKilobytes();

    expect($maxKilobytes)->toBeLessThanOrEqual(CoverImageRules::APP_MAX_KILOBYTES)
        ->toBeLessThanOrEqual(intdiv((int) UploadedFile::getMaxFilesize(), 1024));

    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertInertia(fn ($page) => $page->where('uploads.coverImageMaxBytes', $maxKilobytes * 1024));
});
