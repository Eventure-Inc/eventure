<?php

use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an email invite link sends a guest to registration and remembers which invite it was', function () {
    $invite = EmailInvite::factory()->create();

    $this->get('/i/'.$invite->token)->assertRedirect('/register');

    expect(session('referral_email_invite_id'))->toBe($invite->id);
});

test('an authenticated visitor completes the connection immediately from an email invite link', function () {
    $inviter = User::factory()->create();
    $visitor = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    $this->actingAs($visitor)
        ->get('/i/'.$invite->token)
        ->assertRedirect('/people');

    expect($invite->fresh()->isAccepted())->toBeTrue()
        ->and($invite->fresh()->accepted_user_id)->toBe($visitor->id);

    $connection = Connection::query()->involving($visitor)->sole();

    expect($connection->requested_by)->toBe($inviter->id);
});

test('clicking your own email invite link does not throw', function () {
    $inviter = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    $this->actingAs($inviter)
        ->get('/i/'.$invite->token)
        ->assertRedirect('/people');

    expect(Connection::query()->involving($inviter)->count())->toBe(0);
});

test('an expired or already-accepted email invite link is rejected without an exception', function (string $state) {
    $invite = EmailInvite::factory()->{$state}()->create();

    $this->get('/i/'.$invite->token)->assertRedirect('/login');
})->with(['expired', 'accepted']);

test('an invalid token redirects a guest to login and an authenticated user to the people page', function () {
    $this->get('/i/not-a-real-token')->assertRedirect('/login');

    $user = User::factory()->create();
    $this->actingAs($user)->get('/i/not-a-real-token')->assertRedirect('/people');
});

test('a personal invite link sends a guest to registration and remembers the inviter', function () {
    $owner = User::factory()->create();

    $this->get('/i/'.$owner->invite_token)->assertRedirect('/register');

    expect(session('referral_inviter_id'))->toBe($owner->id);
});

test('an authenticated visitor requests a connection through a personal link, which the owner must approve', function () {
    $owner = User::factory()->create();
    $visitor = User::factory()->create();

    $this->actingAs($visitor)
        ->get('/i/'.$owner->invite_token)
        ->assertRedirect('/people');

    $connection = Connection::query()->involving($owner)->sole();

    expect($connection->requested_by)->toBe($visitor->id)
        ->and($connection->isPending())->toBeTrue();
});

test('clicking your own personal invite link does not throw', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)
        ->get('/i/'.$owner->invite_token)
        ->assertRedirect('/people');

    expect(Connection::query()->involving($owner)->count())->toBe(0);
});

test('the registration page shows who invited you, from an email invite link', function () {
    $inviter = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    $this->get('/i/'.$invite->token);

    $this->get('/register')
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Register')
            ->where('referral.kind', 'email_invite')
            ->where('referral.email', $invite->email)
            ->where('referral.inviterName', $inviter->first_name)
        );
});

test('registering through an email invite link verifies the new account and creates a pending request from the inviter', function () {
    $inviter = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create(['email' => 'invited@example.com']);

    $this->get('/i/'.$invite->token)->assertRedirect('/register');

    $this->post('/register', [
        'first_name' => 'Invited',
        'last_name' => 'Person',
        'email' => 'invited@example.com',
        'password' => 'Valid-Pass-123!',
        'password_confirmation' => 'Valid-Pass-123!',
    ])->assertRedirect('/');

    $newUser = User::where('email', 'invited@example.com')->firstOrFail();

    expect($newUser->hasVerifiedEmail())->toBeTrue();

    $connection = Connection::query()->involving($newUser)->sole();

    expect($connection->requested_by)->toBe($inviter->id)
        ->and($connection->source)->toBe('email_invite');

    expect($invite->fresh()->isAccepted())->toBeTrue();
});

test('registering through a personal invite link still requires email verification', function () {
    $owner = User::factory()->create();

    $this->get('/i/'.$owner->invite_token)->assertRedirect('/register');

    $this->post('/register', [
        'first_name' => 'New',
        'last_name' => 'Friend',
        'email' => 'newfriend@example.com',
        'password' => 'Valid-Pass-123!',
        'password_confirmation' => 'Valid-Pass-123!',
    ])->assertRedirect('/');

    $newUser = User::where('email', 'newfriend@example.com')->firstOrFail();

    expect($newUser->hasVerifiedEmail())->toBeFalse();

    $connection = Connection::query()->involving($newUser)->sole();

    expect($connection->requested_by)->toBe($newUser->id)
        ->and($connection->otherUser($newUser)->id)->toBe($owner->id);
});
