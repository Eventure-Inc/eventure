<?php

use App\Actions\EventPlanner\GenerateThemeImage;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.gemini.key' => 'gemini-test-key',
        'services.gemini.text_model' => 'text-model',
        'services.gemini.image_model' => 'image-model',
        'services.gemini.base_url' => 'https://gemini.test/v1beta',
        'services.google_places.key' => 'places-test-key',
        'services.google_places.base_url' => 'https://places.test/v1',
        'services.google_geocoding.base_url' => 'https://geocoding.test',
    ]);
});

/**
 * A Gemini generateContent response whose text is the given JSON.
 *
 * @param  array<string, mixed>  $json
 * @return array<string, mixed>
 */
function geminiAnswer(array $json): array
{
    return ['candidates' => [['content' => ['parts' => [['text' => json_encode($json)]]]]]];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function plannerAnswer(array $overrides = []): array
{
    return [
        'reply' => 'Looking for outdoor graduation venues in Flint.',
        'criteria' => [
            'event_type' => 'graduation party',
            'venue_type' => 'park pavilion',
            'area' => 'Flint, MI',
            'group_size' => 50,
            'budget' => null,
            'setting' => 'outdoor',
            'requirements' => [],
        ],
        'search_query' => 'outdoor pavilion for graduation party in Flint, MI',
        'themes' => [
            ['title' => 'Backyard graduation cookout', 'description' => 'Burgers and balloons.', 'icon' => 'school', 'image_subject' => 'graduation cap and grill'],
            ['title' => 'Formal graduation dinner', 'description' => 'Toast the grad.', 'icon' => 'made-up-icon', 'image_subject' => 'dinner table and diploma'],
        ],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function googlePlace(string $id, array $overrides = []): array
{
    return [
        'id' => $id,
        'displayName' => ['text' => "Venue {$id}"],
        'formattedAddress' => "{$id} Saginaw St, Flint, MI 48502, USA",
        'location' => ['latitude' => 43.0175, 'longitude' => -83.6893],
        'rating' => 4.6,
        'userRatingCount' => 210,
        'primaryTypeDisplayName' => ['text' => 'Park'],
        'googleMapsUri' => "https://maps.google.com/?cid={$id}",
        'businessStatus' => 'OPERATIONAL',
        'photos' => [[
            'name' => "places/{$id}/photos/photo{$id}",
            'authorAttributions' => [['displayName' => 'Sam Photographer', 'uri' => 'https://maps.google.com/contrib/1']],
        ]],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function plannerRequest(array $overrides = []): array
{
    return array_merge([
        'messages' => [
            ['role' => 'user', 'content' => 'Find me a place for a graduation party in Flint.'],
            ['role' => 'assistant', 'content' => 'Sounds fun! Any preferences?'],
            ['role' => 'user', 'content' => 'Something outdoors.'],
        ],
        'criteria' => [
            'event_type' => 'graduation party',
            'area' => 'Flint, MI',
            'requirements' => [],
        ],
    ], $overrides);
}

/**
 * A Google Geocoding API response resolving to the given city/state.
 *
 * @return array<string, mixed>
 */
function geocodeResult(string $city, string $state): array
{
    return [
        'status' => 'OK',
        'results' => [[
            'address_components' => [
                ['long_name' => $city, 'short_name' => $city, 'types' => ['locality', 'political']],
                ['long_name' => $state, 'short_name' => $state, 'types' => ['administrative_area_level_1', 'political']],
            ],
        ]],
    ];
}

test('guests cannot use the planner', function () {
    $this->postJson('/event-planner/messages', plannerRequest())->assertUnauthorized();
});

test('the planner answers with real venues from Google Places for what Gemini understood', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => [
            googlePlace('A'),
            googlePlace('Closed', ['businessStatus' => 'CLOSED_PERMANENTLY']),
            googlePlace('B'),
            googlePlace('C'),
            googlePlace('D'),
            googlePlace('E'),
        ]]),
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk()
        ->assertJsonPath('reply', 'Looking for outdoor graduation venues in Flint.')
        ->assertJsonPath('criteria.setting', 'outdoor')
        ->assertJsonPath('criteria.group_size', 50)
        ->assertJsonPath('themes.0.title', 'Backyard graduation cookout')
        ->assertJsonPath('themes.0.imageSubject', 'graduation cap and grill')
        ->assertJsonPath('themes.1.icon', 'confetti')
        ->assertJsonPath('venueNotice', null)
        ->assertJsonCount(4, 'venues')
        ->assertJsonPath('venues.0.placeId', 'A')
        ->assertJsonPath('venues.0.name', 'Venue A')
        ->assertJsonPath('venues.0.rating', 4.6)
        ->assertJsonPath('venues.0.photoAttributions.0.name', 'Sam Photographer');

    expect(collect($response->json('venues'))->pluck('placeId')->all())->toBe(['A', 'B', 'C', 'D'])
        ->and($response->json('venues.0.photoUrl'))->toContain('/event-planner/photo?name=places');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'places.test/v1/places:searchText')
        && $request['textQuery'] === 'outdoor pavilion for graduation party in Flint, MI'
        && $request->hasHeader('X-Goog-Api-Key', 'places-test-key')
        && str_contains($request->header('X-Goog-FieldMask')[0], 'places.formattedAddress'));
});

test('coordinates from the browser bias the Places search toward the host', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => [googlePlace('A')]]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest([
            'latitude' => 43.0125,
            'longitude' => -83.6875,
        ]))
        ->assertOk();

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'places.test/v1/places:searchText')
        || ($request['locationBias']['circle']['center']['latitude'] === 43.0125
            && $request['locationBias']['circle']['center']['longitude'] === -83.6875
            && $request['locationBias']['circle']['radius'] === 50000.0));
});

test("coordinates fill in the host's area when they haven't given one, so Gemini isn't asked for it", function () {
    Http::fake([
        'geocoding.test/*' => Http::response(geocodeResult('Flint', 'MI')),
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => []]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest([
            'criteria' => ['event_type' => 'graduation party', 'area' => null, 'requirements' => []],
            'latitude' => 43.0125,
            'longitude' => -83.6875,
        ]))
        ->assertOk();

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'geocoding.test')
        || $request['latlng'] === '43.0125,-83.6875');

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'gemini.test')
        || str_contains($request['systemInstruction']['parts'][0]['text'], '"area":"Flint, MI"'));
});

test("coordinates don't override an area the host already gave", function () {
    Http::fake([
        'geocoding.test/*' => Http::response(geocodeResult('Flint', 'MI')),
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => []]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest([
            'criteria' => ['event_type' => 'graduation party', 'area' => 'Chicago, IL', 'requirements' => []],
            'latitude' => 43.0125,
            'longitude' => -83.6875,
        ]))
        ->assertOk();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'geocoding.test'));

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'gemini.test')
        || str_contains($request['systemInstruction']['parts'][0]['text'], '"area":"Chicago, IL"'));
});

test('no location bias is sent when the browser gave no coordinates', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => []]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk();

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'places.test/v1/places:searchText')
        || ! array_key_exists('locationBias', $request->data()));
});

test('follow-up messages are sent to Gemini with the whole conversation and the criteria so far', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer())),
        'places.test/*' => Http::response(['places' => []]),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk();

    Http::assertSent(function (Request $request) {
        if (! str_contains($request->url(), 'gemini.test/v1beta/models/text-model:generateContent')) {
            return false;
        }

        $turns = collect($request['contents'])->map(fn (array $turn) => [$turn['role'], $turn['parts'][0]['text']]);

        return $turns->all() === [
            ['user', 'Find me a place for a graduation party in Flint.'],
            ['model', 'Sounds fun! Any preferences?'],
            ['user', 'Something outdoors.'],
        ] && str_contains($request['systemInstruction']['parts'][0]['text'], '"area":"Flint, MI"')
            && $request->hasHeader('x-goog-api-key', 'gemini-test-key');
    });
});

test('no venue search runs when Gemini still needs to ask a question', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer([
            'reply' => 'Which city are you thinking of?',
            'search_query' => null,
        ]))),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk()
        ->assertJsonPath('reply', 'Which city are you thinking of?')
        ->assertJsonPath('venues', null);

    Http::assertSentCount(1);
});

test('values Gemini makes up outside the allowed options are dropped', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer([
            'criteria' => ['budget' => 'free-ish', 'setting' => 'underwater', 'group_size' => -4, 'area' => 'Flint'],
            'search_query' => null,
            'themes' => array_map(fn (string $title) => ['title' => $title, 'description' => '', 'icon' => 'star', 'image_subject' => $title], ['One', 'Two', 'Three', 'Four', 'Five', 'one']),
        ]))),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk()
        ->assertJsonPath('criteria.budget', null)
        ->assertJsonPath('criteria.setting', null)
        ->assertJsonPath('criteria.group_size', null)
        ->assertJsonPath('criteria.area', 'Flint')
        ->assertJsonCount(4, 'themes');
});

test('the planner still answers when venue search is not configured', function () {
    config(['services.google_places.key' => null]);
    Http::fake(['gemini.test/*' => Http::response(geminiAnswer(plannerAnswer()))]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertOk()
        ->assertJsonPath('venues', null)
        ->assertJsonPath('venueNotice', "Venue search isn't set up yet. You can still enter a location yourself.");
});

test('a clear error is returned when Gemini is not configured', function () {
    config(['services.gemini.key' => null]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertStatus(503)
        ->assertJsonPath('message', "AI planning isn't set up yet. You can still enter a location yourself.");
});

test('a Gemini outage is reported without leaking its details', function () {
    Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'internal secret detail']], 400)]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', plannerRequest())
        ->assertStatus(502)
        ->assertJsonMissing(['message' => 'internal secret detail']);
});

test('the conversation must end with the host\'s own message', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', [
            'messages' => [['role' => 'assistant', 'content' => 'Hi!']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('messages');

    Http::assertNothingSent();
});

test('the planner suggests a title, description and cover theme for the chosen venue', function () {
    Http::fake(['gemini.test/*' => Http::response(geminiAnswer([
        'title' => '"Class of 2027 Graduation Celebration"',
        'description' => "We're celebrating graduation! Join us for food and music.",
        'cover_theme' => 'graduation caps tossed into a sunny sky',
        'cover_preset' => 'party',
    ]))]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/details', [
            ...plannerRequest(),
            'venue' => ['name' => 'Riverbank Park', 'address' => 'Flint, MI', 'category' => 'Park'],
        ])
        ->assertOk()
        ->assertJsonPath('title', 'Class of 2027 Graduation Celebration')
        ->assertJsonPath('description', "We're celebrating graduation! Join us for food and music.")
        ->assertJsonPath('coverTheme', 'graduation caps tossed into a sunny sky')
        ->assertJsonPath('coverPreset', 'party');

    Http::assertSent(fn (Request $request) => str_contains($request['systemInstruction']['parts'][0]['text'], 'Riverbank Park'));
});

test('an unknown cover preset suggestion falls back to the default', function () {
    Http::fake(['gemini.test/*' => Http::response(geminiAnswer([
        'title' => 'Lunch',
        'description' => '',
        'cover_theme' => 'lunch',
        'cover_preset' => 'volcano',
    ]))]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/details', [
            ...plannerRequest(),
            'venue' => ['name' => 'Diner'],
        ])
        ->assertOk()
        ->assertJsonPath('coverPreset', Event::DEFAULT_COVER_PRESET);
});

test('a generated cover is saved as one of the host\'s drafts, and reused for the same theme', function () {
    Storage::fake('public');
    Http::fake(['gemini.test/*' => Http::response(['candidates' => [['content' => ['parts' => [
        ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('png-bytes')]],
    ]]]]])]);
    $host = User::factory()->create();

    $first = $this->actingAs($host)
        ->postJson('/event-planner/cover', ['theme' => 'graduation caps and gowns'])
        ->assertOk();

    $name = $first->json('name');

    expect($name)->toMatch('/^[0-9a-f-]{36}\.png$/');
    Storage::disk('public')->assertExists(Event::AI_COVER_DRAFTS_DIRECTORY."/{$host->id}/{$name}");

    $this->actingAs($host)
        ->postJson('/event-planner/cover', ['theme' => 'Graduation caps and gowns'])
        ->assertOk()
        ->assertJsonPath('name', $name);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'models/image-model:generateContent')
        && $request['generationConfig']['imageConfig']['aspectRatio'] === '16:9'
        && str_contains($request['contents'][0]['parts'][0]['text'], 'graduation caps and gowns'));
});

test('a failed cover generation stores nothing', function () {
    Storage::fake('public');
    Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'quota']], 429)]);
    $host = User::factory()->create();

    $this->actingAs($host)
        ->postJson('/event-planner/cover', ['theme' => 'pool party'])
        ->assertStatus(429);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('out-of-credit or rejected-key AI errors report AI as unavailable, without leaking Google\'s message', function (int $geminiStatus) {
    Storage::fake('public');
    Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'Your prepayment credits are depleted.']], $geminiStatus)]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/cover', ['theme' => 'pool party'])
        ->assertStatus(503)
        ->assertJsonMissing(['message' => 'Your prepayment credits are depleted.']);

    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'credits depleted' => 402,
    'invalid key' => 401,
    'key not allowed' => 403,
]);

test('venue photos redirect to Google without exposing the server key', function () {
    Http::fake(['places.test/*' => Http::response(['photoUri' => 'https://lh3.googleusercontent.com/photo123'])]);

    $this->actingAs(User::factory()->create())
        ->get('/event-planner/photo?name=places/ChIJabc/photos/AZphoto')
        ->assertRedirect('https://lh3.googleusercontent.com/photo123');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'places.test/v1/places/ChIJabc/photos/AZphoto/media')
        && $request->hasHeader('X-Goog-Api-Key', 'places-test-key'));
});

test('the photo route only looks up Places photo names', function () {
    $this->actingAs(User::factory()->create())
        ->get('/event-planner/photo?name=../places:searchText')
        ->assertNotFound();

    Http::assertNothingSent();
});

test('theme card illustrations are drawn together with the fast model, then shared by every host', function () {
    Storage::fake('public');
    config(['services.gemini.illustration_model' => 'illustration-model']);
    Http::fake(['gemini.test/*' => Http::response(['candidates' => [['content' => ['parts' => [
        ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode('jpeg-bytes')]],
    ]]]]])]);

    $first = $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/theme-images', ['subjects' => ['Swimming pool with a float', 'disco ball and cherries']])
        ->assertOk();

    expect($first->json('images'))->toHaveCount(2)
        ->and($first->json('images')['disco ball and cherries'])->toEndWith('.jpg');

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/theme-images', ['subjects' => ['swimming pool with a float']])
        ->assertOk()
        ->assertJsonPath('images.swimming pool with a float', $first->json('images')['Swimming pool with a float']);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'models/illustration-model:generateContent')
        && $request['generationConfig']['imageConfig']['aspectRatio'] === '4:3'
        && str_contains($request['contents'][0]['parts'][0]['text'], 'editorial illustration'));
    expect(Storage::disk('public')->files(GenerateThemeImage::DIRECTORY))->toHaveCount(2);
});

test('a theme card whose picture fails comes back empty without failing the others', function () {
    Storage::fake('public');
    Http::fakeSequence('gemini.test/*')
        ->push(['candidates' => [['content' => ['parts' => [
            ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode('png-bytes')]],
        ]]]]])
        ->push(['error' => ['message' => 'quota']], 429);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/theme-images', ['subjects' => ['pool party', 'birthday cake']])
        ->assertOk();

    expect(array_filter($response->json('images')))->toHaveCount(1)
        ->and(Storage::disk('public')->files(GenerateThemeImage::DIRECTORY))->toHaveCount(1);
});

test('theme card pictures report an error and store nothing when Gemini is not configured', function () {
    Storage::fake('public');
    config(['services.gemini.key' => null]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/theme-images', ['subjects' => ['birthday cake']])
        ->assertStatus(503);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('at most four theme card pictures are drawn per request', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/theme-images', ['subjects' => ['a', 'b', 'c', 'd', 'e']])
        ->assertUnprocessable();

    Http::assertNothingSent();
});

test('once the host has picked a theme, no more theme cards are offered', function () {
    Http::fake([
        'gemini.test/*' => Http::response(geminiAnswer(plannerAnswer(['search_query' => null]))),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/event-planner/messages', [...plannerRequest(), 'theme' => 'Beach Volleyball Bash'])
        ->assertOk()
        ->assertJsonCount(0, 'themes');

    Http::assertSent(fn (Request $request) => str_contains(
        $request['systemInstruction']['parts'][0]['text'],
        'already picked the theme "Beach Volleyball Bash"',
    ));
});
