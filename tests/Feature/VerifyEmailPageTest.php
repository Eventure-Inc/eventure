<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('an unverified user sees the verify email page', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/email/verify')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/VerifyEmail')
            ->where('status', null)
        );
});

test('an already verified user is redirected away from the verify email page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/email/verify')
        ->assertRedirect('/');
});

test('resending flashes a status and sends the notification', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post('/email/verification-notification')
        ->assertRedirect()
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('a guest is redirected to login from the verify email page', function () {
    $this->get('/email/verify')->assertRedirect('/login');
});
