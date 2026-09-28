<?php

use App\Models\User;

test('a user can delete their account with the correct password', function () {
    $user = User::factory()->create(['password' => 'correct-password']);

    $this->actingAs($user)
        ->delete('/profile', ['password' => 'correct-password'])
        ->assertRedirect('/login')
        ->assertSessionHas('status', 'Your account has been deleted.');

    $this->assertGuest();
    expect(User::find($user->id))->toBeNull();
});

test('an incorrect password does not delete the account', function () {
    $user = User::factory()->create(['password' => 'correct-password']);

    $this->actingAs($user)
        ->delete('/profile', ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password', null, 'deleteAccount');

    $this->assertAuthenticatedAs($user);
    expect(User::find($user->id))->not->toBeNull();
});

test('a missing password does not delete the account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete('/profile', [])
        ->assertSessionHasErrors('password', null, 'deleteAccount');

    expect(User::find($user->id))->not->toBeNull();
});

test('a guest cannot delete an account', function () {
    $user = User::factory()->create();

    $this->delete('/profile', ['password' => 'password'])
        ->assertRedirect('/login');

    expect(User::find($user->id))->not->toBeNull();
});
