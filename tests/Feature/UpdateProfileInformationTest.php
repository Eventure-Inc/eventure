<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('a user can update their profile information', function () {
    $user = User::factory()->create([
        'first_name' => 'Old',
        'last_name' => 'Name',
        'email' => 'old@example.com',
    ]);

    $this->actingAs($user)
        ->put('/user/profile-information', [
            'first_name' => 'New',
            'last_name' => 'Person',
            'display_name' => 'Newbie',
            'email' => 'old@example.com',
            'phone_number' => '555-0100',
            'timezone' => 'America/Detroit',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'profile-information-updated');

    $user->refresh();

    expect($user->first_name)->toBe('New')
        ->and($user->last_name)->toBe('Person')
        ->and($user->display_name)->toBe('Newbie')
        ->and($user->phone_number)->toBe('555-0100')
        ->and($user->timezone)->toBe('America/Detroit');
});

test('changing the email address requires re-verification', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'old@example.com']);

    $this->actingAs($user)->put('/user/profile-information', [
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
        'email' => 'new@example.com',
        'timezone' => $user->timezone,
    ]);

    $user->refresh();

    expect($user->email)->toBe('new@example.com')
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('profile updates are validated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/user/profile-information', [
            'first_name' => '',
            'last_name' => $user->last_name,
            'email' => $user->email,
            'timezone' => $user->timezone,
        ])
        ->assertSessionHasErrors('first_name', null, 'updateProfileInformation');
});
