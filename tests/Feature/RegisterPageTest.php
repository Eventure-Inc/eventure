<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the registration page renders', function () {
    $this->get('/register')
        ->assertInertia(fn (Assert $page) => $page->component('auth/Register'));
});

test('a guest can register with valid data', function () {
    $this->post('/register', [
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect('/');

    $this->assertAuthenticated();
    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();
});

test('an authenticated user is redirected away from the registration page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/register')
        ->assertRedirect('/');
});
