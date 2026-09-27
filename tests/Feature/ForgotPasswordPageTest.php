<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('the forgot password page renders', function () {
    $this->get('/forgot-password')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('status', null)
        );
});

test('requesting a reset link for a known email sends the notification and flashes a status', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertRedirect()
        ->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('requesting a reset link for an unknown email fails validation', function () {
    Notification::fake();

    $this->post('/forgot-password', ['email' => 'nobody@example.com'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

test('an authenticated user is redirected away from the forgot password page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/forgot-password')
        ->assertRedirect('/');
});
