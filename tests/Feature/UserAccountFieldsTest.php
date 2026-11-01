<?php

use App\Models\User;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registrationData(array $overrides = []): array
{
    return [
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'password' => 'Valid-Pass-123!',
        'password_confirmation' => 'Valid-Pass-123!',
        ...$overrides,
    ];
}

test('new users receive a unique invite token', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    expect($first->invite_token)->toHaveLength(32)
        ->and($second->invite_token)->toHaveLength(32)
        ->and($first->invite_token)->not->toBe($second->invite_token);
});

test('the invite token is hidden when a user is serialized', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKey('invite_token');
});

test('new users receive a unique calendar feed token', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    expect($first->calendar_feed_token)->toHaveLength(32)
        ->and($second->calendar_feed_token)->toHaveLength(32)
        ->and($first->calendar_feed_token)->not->toBe($second->calendar_feed_token);
});

test('the calendar feed token is hidden when a user is serialized', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKey('calendar_feed_token');
});

test('registration stores the submitted timezone', function () {
    $this->post('/register', registrationData(['timezone' => 'America/Detroit']));

    expect(User::where('email', 'test@example.com')->value('timezone'))->toBe('America/Detroit');
});

test('registration falls back to the application timezone', function () {
    $this->post('/register', registrationData());

    expect(User::where('email', 'test@example.com')->value('timezone'))->toBe(config('app.timezone'));
});

test('registration rejects an invalid timezone', function () {
    $this->post('/register', registrationData(['timezone' => 'Mars/Olympus_Mons']))
        ->assertSessionHasErrors('timezone');

    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});

test('users are not administrators by default', function () {
    $this->post('/register', registrationData(['is_admin' => true]));

    expect(User::where('email', 'test@example.com')->firstOrFail()->is_admin)->toBeFalse()
        ->and(User::factory()->admin()->create()->is_admin)->toBeTrue();
});
