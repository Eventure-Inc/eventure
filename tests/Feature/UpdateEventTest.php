<?php

use App\Jobs\SendEventUpdatedNotifications;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventCapacityReducedNotification;
use App\Notifications\EventUpdatedNotification;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

test('guests are sent to the login page', function () {
    $event = Event::factory()->create();

    $this->patch("/events/{$event->id}", ['name' => 'New name'])->assertRedirect('/login');
});

test('only the host can update an event', function () {
    $event = Event::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->patch("/events/{$event->id}", validEventPayload())
        ->assertForbidden();
});

test('a host can change the event to a place chosen from the location autocomplete', function () {
    $event = Event::factory()->create(['location' => '2120 Kentucky Ave']);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, [
            'place_id' => 'ChIJE33pupCBI4gRdasOUgrLnMg',
            'formatted_address' => '2120 Kentucky Ave, Flint, MI 48506, USA',
        ]))
        ->assertSessionHasNoErrors();

    expect($event->fresh())
        ->place_id->toBe('ChIJE33pupCBI4gRdasOUgrLnMg')
        ->formatted_address->toBe('2120 Kentucky Ave, Flint, MI 48506, USA');
});

test('a host can switch to an uploaded cover without emailing attendees', function () {
    Bus::fake();
    Storage::fake('public');

    $event = Event::factory()->create(['cover_preset' => 'sports']);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, [
            'cover_image' => UploadedFile::fake()->create('new.jpg', 100, 'image/jpeg'),
        ]))
        ->assertSessionHasNoErrors();

    $event->refresh();

    expect($event->cover_preset)->toBeNull();
    Storage::disk('public')->assertExists($event->cover_image_path);
    Bus::assertNotDispatched(SendEventUpdatedNotifications::class);
});

test('uploading a new cover removes the one it replaces', function () {
    Storage::fake('public');

    $oldPath = UploadedFile::fake()->create('old.jpg', 100, 'image/jpeg')->store('event-covers', 'public');
    $event = Event::factory()->create(['cover_image_path' => $oldPath]);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, [
            'cover_image' => UploadedFile::fake()->create('new.jpg', 100, 'image/jpeg'),
        ]))
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($event->fresh()->cover_image_path);
});

test('choosing a preset replaces an uploaded cover', function () {
    Storage::fake('public');

    $oldPath = UploadedFile::fake()->create('old.jpg', 100, 'image/jpeg')->store('event-covers', 'public');
    $event = Event::factory()->create(['cover_image_path' => $oldPath]);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, ['cover_preset' => 'party']))
        ->assertSessionHasNoErrors();

    $event->refresh();

    expect($event->cover_image_path)->toBeNull()
        ->and($event->coverUrl())->toEndWith('/images/event-covers/party.jpg');
    Storage::disk('public')->assertMissing($oldPath);
});

test('saving other changes keeps the current cover', function () {
    Storage::fake('public');

    $path = UploadedFile::fake()->create('keep.jpg', 100, 'image/jpeg')->store('event-covers', 'public');
    $event = Event::factory()->create(['cover_image_path' => $path]);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, ['name' => 'Renamed', 'cover_preset' => null]))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->cover_image_path)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

test('an event cannot be updated after it has ended', function () {
    $event = Event::factory()->past()->create();

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", validEventPayload())
        ->assertForbidden();
});

test('the start time cannot be moved into the past', function () {
    $event = Event::factory()->create();

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", validEventPayload([
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ]))
        ->assertInvalid('starts_at');

    expect($event->fresh()->starts_at->eq($event->starts_at))->toBeTrue();
});

test('an ongoing event can be edited without changing its already-past start time', function () {
    $startsAt = now()->subMinutes(10)->startOfMinute();
    $event = Event::factory()->create([
        'host_id' => User::factory()->create(['timezone' => 'UTC'])->id,
        'starts_at' => $startsAt,
        'ends_at' => now()->addHour(),
    ]);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", validEventPayload([
            'location' => 'New location',
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        ]))
        ->assertValid()
        ->assertRedirect();

    expect($event->fresh()->location)->toBe('New location');
});

test('a cancelled event cannot be updated', function () {
    $event = Event::factory()->cancelled()->create();

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", validEventPayload())
        ->assertForbidden();
});

test('the host can update basic details', function () {
    $event = Event::factory()->create(['name' => 'Old name']);

    $this->actingAs($event->host)
        ->from('/')
        ->patch("/events/{$event->id}", validEventPayload(['name' => 'New name']))
        ->assertRedirect('/')
        ->assertSessionHas('status');

    expect($event->fresh()->name)->toBe('New name');
});

test('saving with no actual changes does not queue a notification or stamp details_updated_at', function () {
    Bus::fake();

    $event = Event::factory()->create();

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload([
        'name' => $event->name,
        'description' => $event->description,
        'location' => $event->location,
        'starts_at' => $event->starts_at->setTimezone($event->host->timezone)->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->setTimezone($event->host->timezone)->format('Y-m-d\TH:i'),
        'capacity' => $event->capacity,
        'reminder_offset' => $event->reminder_offset,
    ]));

    expect($event->fresh()->details_updated_at)->toBeNull();
    Bus::assertNotDispatched(SendEventUpdatedNotifications::class);
});

test('changing a detail stamps details_updated_at and queues a delayed notification', function () {
    Bus::fake();

    $event = Event::factory()->create(['location' => 'Old location']);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['location' => 'New location']));

    $event->refresh();

    expect($event->details_updated_at)->not->toBeNull();

    Bus::assertDispatched(
        fn (SendEventUpdatedNotifications $job) => $job->eventId === $event->id
            && $job->detailsUpdatedAt->eq($event->details_updated_at),
    );
});

test('only the latest edit\'s delayed job actually sends the notification', function () {
    // The queue runs synchronously in tests, so without Bus::fake() the
    // delayed job would execute (and resolve its staleness check) during
    // the patch() call itself, instead of 2 minutes later as in production.
    Bus::fake();
    Notification::fake();

    $event = Event::factory()->create(['location' => 'Original']);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['location' => 'First edit']));
    $staleSnapshot = $event->fresh()->details_updated_at;

    $this->travel(1)->minutes();

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['location' => 'Second edit']));
    $event->refresh();

    // The job dispatched for the first edit is now stale.
    (new SendEventUpdatedNotifications($event->id, $staleSnapshot))->handle();
    Notification::assertNothingSent();

    // The job dispatched for the second (latest) edit still matches.
    (new SendEventUpdatedNotifications($event->id, $event->details_updated_at))->handle();
    Notification::assertSentTo($invitee, EventUpdatedNotification::class);
});

test('rescheduling an event re-arms a reminder that already went out for the old time', function () {
    $event = Event::factory()->create([
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'reminder_sent_at' => now()->subMinute(),
    ]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", currentEventPayload($event, [
        'starts_at' => now()->addDays(2)->setTimezone($event->host->timezone)->format('Y-m-d H:i:s'),
        'ends_at' => now()->addDays(2)->addHours(2)->setTimezone($event->host->timezone)->format('Y-m-d H:i:s'),
    ]));

    expect($event->fresh()->reminder_sent_at)->toBeNull();
});

test('changing the reminder offset re-arms a reminder that already went out', function () {
    $event = Event::factory()->create([
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'reminder_offset' => 60,
        'reminder_sent_at' => now()->subMinute(),
    ]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", currentEventPayload($event, [
        'reminder_offset' => 120,
    ]));

    expect($event->fresh()->reminder_sent_at)->toBeNull();
});

test('saving an unrelated detail does not disturb an already-sent reminder', function () {
    $event = Event::factory()->create([
        'location' => 'Old location',
        'reminder_sent_at' => now()->subMinute(),
    ]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", currentEventPayload($event, [
        'location' => 'New location',
    ]));

    expect($event->fresh()->reminder_sent_at)->not->toBeNull();
});

test('the update notification goes to invited, going, and waitlisted invitees, not declined ones', function () {
    Bus::fake();
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create(['location' => 'Original']);
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);
    $waitlisted = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $waitlisted->id]);
    $invited = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invited->id]);
    $declined = User::factory()->create();
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $declined->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['location' => 'New location']));

    (new SendEventUpdatedNotifications($event->id, $event->fresh()->details_updated_at))->handle();

    Notification::assertSentTo($going, EventUpdatedNotification::class);
    Notification::assertSentTo($waitlisted, EventUpdatedNotification::class);
    Notification::assertSentTo($invited, EventUpdatedNotification::class);
    Notification::assertNotSentTo($declined, EventUpdatedNotification::class);
});

test('the update notification is emailed and shown in the bell', function () {
    Bus::fake([SendEventUpdatedNotifications::class]);

    $event = Event::factory()->create(['name' => 'Game Night', 'location' => 'Original']);
    $event->host->update(['first_name' => 'Jason', 'last_name' => 'Rogers']);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload([
        'name' => 'Game Night',
        'location' => 'New location',
    ]));

    (new SendEventUpdatedNotifications($event->id, $event->fresh()->details_updated_at))->handle();

    $notification = $invitee->unreadNotifications()->sole();

    expect($notification->type)->toBe(EventUpdatedNotification::class)
        ->and($notification->data['eventId'])->toBe($event->id)
        ->and($notification->data['message'])->toBe('Jason Rogers updated "Game Night"');
});

test('lowering capacity below the going count demotes the most recently accepted invitees and notifies them', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(3)->create();

    $earliest = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $earliest->id, 'responded_at' => now()->subMinutes(30)]);
    $middle = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $middle->id, 'responded_at' => now()->subMinutes(20)]);
    $mostRecent = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $mostRecent->id, 'responded_at' => now()->subMinutes(10)]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['capacity' => 2]));

    $earliestInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $earliest->id)->first();
    $middleInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $middle->id)->first();
    $mostRecentInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $mostRecent->id)->first();

    expect($earliestInvitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($middleInvitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($mostRecentInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($mostRecentInvitation->position)->toBe(1);

    Notification::assertSentTo($mostRecent, EventCapacityReducedNotification::class);
    Notification::assertNotSentTo($earliest, EventCapacityReducedNotification::class);
    Notification::assertNotSentTo($middle, EventCapacityReducedNotification::class);
});

test('lowering capacity that still fits everyone demotes and notifies nobody', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(5)->create();
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['capacity' => 3]));

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $going->id)->first()->status)
        ->toBe(EventInvitation::STATUS_GOING);

    Notification::assertNotSentTo($going, EventCapacityReducedNotification::class);
});

test('raising capacity promotes the front of the waitlist and notifies them', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);

    $first = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $first->id, 'responded_at' => now()->subMinutes(20)]);
    $second = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $second->id, 'responded_at' => now()->subMinutes(10)]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['capacity' => 2]));

    $firstInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $first->id)->first();
    $secondInvitation = EventInvitation::query()->where('event_id', $event->id)->where('user_id', $second->id)->first();

    expect($firstInvitation->status)->toBe(EventInvitation::STATUS_GOING)
        ->and($secondInvitation->status)->toBe(EventInvitation::STATUS_WAITLISTED)
        ->and($secondInvitation->position)->toBe(1);

    Notification::assertSentTo($first, WaitlistPromotedNotification::class);
    Notification::assertNotSentTo($second, WaitlistPromotedNotification::class);
});

test('raising capacity to unlimited promotes the entire waitlist', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create();
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);

    $first = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $first->id]);
    $second = User::factory()->create();
    EventInvitation::factory()->waitlisted(2)->create(['event_id' => $event->id, 'user_id' => $second->id]);

    $this->actingAs($event->host)->patch("/events/{$event->id}", validEventPayload(['capacity' => null]));

    expect(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $first->id)->first()->status)->toBe(EventInvitation::STATUS_GOING)
        ->and(EventInvitation::query()->where('event_id', $event->id)->where('user_id', $second->id)->first()->status)->toBe(EventInvitation::STATUS_GOING);

    Notification::assertSentTo($first, WaitlistPromotedNotification::class);
    Notification::assertSentTo($second, WaitlistPromotedNotification::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function currentEventPayload(Event $event, array $overrides = []): array
{
    return array_merge([
        'name' => $event->name,
        'description' => $event->description,
        'location' => $event->location,
        'starts_at' => $event->starts_at->setTimezone($event->host->timezone)->format('Y-m-d H:i:s'),
        'ends_at' => $event->ends_at->setTimezone($event->host->timezone)->format('Y-m-d H:i:s'),
        'capacity' => $event->capacity,
        'reminder_offset' => $event->reminder_offset,
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validEventPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'An event',
        'description' => null,
        'location' => 'Somewhere',
        'starts_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'ends_at' => now()->addDays(3)->addHours(2)->format('Y-m-d\TH:i'),
        'capacity' => null,
        'reminder_offset' => 60,
    ], $overrides);
}

test('switching an event to a custom place name drops its address and map details', function () {
    $event = Event::factory()->create([
        'location' => 'Riverbank Park',
        'location_type' => Event::LOCATION_GOOGLE_PLACE,
        'place_id' => 'ChIJriverbank',
        'formatted_address' => '500 Saginaw St, Flint, MI 48502, USA',
        'latitude' => 43.0175,
        'longitude' => -83.6893,
    ]);

    $this->actingAs($event->host)
        ->patch("/events/{$event->id}", currentEventPayload($event, [
            'location' => "Tyler's House",
            'location_type' => Event::LOCATION_CUSTOM,
            'place_id' => 'ChIJriverbank',
            'formatted_address' => '500 Saginaw St, Flint, MI 48502, USA',
        ]))
        ->assertSessionHasNoErrors();

    expect($event->fresh())
        ->location->toBe("Tyler's House")
        ->location_type->toBe(Event::LOCATION_CUSTOM)
        ->place_id->toBeNull()
        ->formatted_address->toBeNull()
        ->latitude->toBeNull();
});
