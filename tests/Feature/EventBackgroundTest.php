<?php

use App\Actions\Events\CreateEvent;
use App\Jobs\GenerateEventBackground;
use App\Models\Connection;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('public');

    config([
        'services.gemini.key' => 'gemini-test-key',
        'services.gemini.base_url' => 'https://gemini.test/v1beta',
        'services.gemini.text_model' => 'text-model',
        'services.gemini.image_model' => 'image-model',
    ]);
});

/**
 * @return array<string, mixed>
 */
function geminiImage(): array
{
    return ['candidates' => [['content' => ['parts' => [
        ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('png-bytes')]],
    ]]]]];
}

test('creating an event paints its themed background after the response, keeping the theme the host picked', function () {
    Bus::fake();
    $host = User::factory()->create();
    $friend = User::factory()->create();
    Connection::factory()->accepted()->create(['user_1_id' => $host->id, 'user_2_id' => $friend->id]);

    $event = app(CreateEvent::class)->create($host, [
        'name' => 'Class of 2027 bash',
        'location' => "Tyler's House",
        'location_type' => Event::LOCATION_CUSTOM,
        'theme' => 'Backyard graduation cookout: graduation cap and grill',
        'starts_at' => now()->addWeek()->format('Y-m-d H:i'),
        'ends_at' => now()->addWeek()->addHours(3)->format('Y-m-d H:i'),
        'reminder_offset' => 60,
        'invitee_ids' => [$friend->id],
    ]);

    expect($event->theme)->toBe('Backyard graduation cookout: graduation cap and grill');
    Bus::assertDispatchedAfterResponse(GenerateEventBackground::class, fn (GenerateEventBackground $job) => $job->eventId === $event->id);
});

/**
 * @param  array<string, mixed>  $direction
 */
function fakeArtDirection(array $direction): void
{
    Http::fake([
        'gemini.test/v1beta/models/text-model*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode($direction)],
        ]]]]]),
        'gemini.test/v1beta/models/image-model*' => Http::response(geminiImage()),
    ]);
}

test('an event with a chosen theme gets a pattern background art-directed from that theme', function () {
    fakeArtDirection([
        'theme' => 'sun-soaked pool afternoon',
        'objects' => ['pool floats', 'sunglasses', 'citrus slices', 'palm leaves'],
        'palette' => 'teal, tangerine, cream and ink navy',
    ]);
    $event = Event::factory()->create(['theme' => 'pool party: pool float and sunglasses']);

    GenerateEventBackground::dispatchSync($event->id);

    $event->refresh();
    expect($event->background_image_path)->toStartWith('event-backgrounds/')
        ->and($event->theme)->toBe('pool party: pool float and sunglasses')
        ->and($event->backgroundUrl())->not->toBeNull();
    Storage::disk('public')->assertExists($event->background_image_path);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'text-model')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'pool float and sunglasses'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'image-model')
        && $request['generationConfig']['imageConfig']['aspectRatio'] === '1:1'
        && str_contains($request['contents'][0]['parts'][0]['text'], 'seamless')
        && str_contains($request['contents'][0]['parts'][0]['text'], 'pool floats, sunglasses, citrus slices, palm leaves')
        && str_contains($request['contents'][0]['parts'][0]['text'], 'teal, tangerine, cream and ink navy'));
});

test('a manually created event has its theme read from its name and description', function () {
    fakeArtDirection([
        'theme' => 'competitive summer volleyball on the sand',
        'objects' => ['volleyballs', 'nets', 'whistles'],
        'palette' => 'sand, coral, navy and white',
    ]);
    $event = Event::factory()->create(['name' => 'Summer volleyball tournament', 'theme' => null]);

    GenerateEventBackground::dispatchSync($event->id);

    expect($event->fresh())
        ->theme->toBe('competitive summer volleyball on the sand')
        ->background_image_path->not->toBeNull();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'text-model')
        && str_contains($request['systemInstruction']['parts'][0]['text'], 'Summer volleyball tournament'));
});

test('a failed background leaves the event usable, falling back to its cover', function () {
    Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'quota']], 429)]);
    $event = Event::factory()->create(['theme' => 'birthday']);

    GenerateEventBackground::dispatchSync($event->id);

    expect($event->fresh()->background_image_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('no background is painted without a Gemini key, or for a cancelled event', function () {
    Http::fake();
    $cancelled = Event::factory()->cancelled()->create(['theme' => 'birthday']);
    GenerateEventBackground::dispatchSync($cancelled->id);

    config(['services.gemini.key' => null]);
    $unconfigured = Event::factory()->create(['theme' => 'birthday']);
    GenerateEventBackground::dispatchSync($unconfigured->id);

    Http::assertNothingSent();
});
