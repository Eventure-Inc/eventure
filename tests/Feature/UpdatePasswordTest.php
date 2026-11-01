<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('a user can update their password with the correct current password', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->put('/user/password', [
            'current_password' => 'old-password',
            'password' => 'Valid-Pass-123!',
            'password_confirmation' => 'Valid-Pass-123!',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'password-updated');

    expect(Hash::check('Valid-Pass-123!', $user->fresh()->password))->toBeTrue();
});

test('an incorrect current password does not update the password', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->put('/user/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasErrors('current_password', null, 'updatePassword');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('a mismatched password confirmation fails validation', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    $this->actingAs($user)
        ->put('/user/password', [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'does-not-match',
        ])
        ->assertSessionHasErrors('password', null, 'updatePassword');

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('a guest cannot update a password', function () {
    $this->put('/user/password', [
        'current_password' => 'old-password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect('/login');
});
