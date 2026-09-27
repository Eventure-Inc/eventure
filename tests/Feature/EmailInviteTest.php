<?php

use App\Models\EmailInvite;
use App\Models\User;

test('new invites receive a unique token, sent time, and 7-day expiry', function () {
    $first = EmailInvite::factory()->create();
    $second = EmailInvite::factory()->create();

    expect($first->token)->toHaveLength(32)
        ->and($second->token)->toHaveLength(32)
        ->and($first->token)->not->toBe($second->token)
        ->and($first->sent_at->diffInDays($first->expires_at))->toBe(7.0);
});

test('the token is hidden when an invite is serialized', function () {
    $invite = EmailInvite::factory()->create();

    expect($invite->toArray())->not->toHaveKey('token');
});

test('an invite is not accepted or expired by default', function () {
    $invite = EmailInvite::factory()->create();

    expect($invite->isAccepted())->toBeFalse()
        ->and($invite->isExpired())->toBeFalse();
});

test('the accepted factory state marks an invite as accepted', function () {
    $invite = EmailInvite::factory()->accepted()->create();

    expect($invite->isAccepted())->toBeTrue()
        ->and($invite->acceptedUser)->toBeInstanceOf(User::class);
});

test('the expired factory state marks an invite as expired', function () {
    $invite = EmailInvite::factory()->expired()->create();

    expect($invite->isExpired())->toBeTrue();
});

test('an invite belongs to its inviter, and a user can list the invites they sent', function () {
    $inviter = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    expect($invite->inviter)->toBeInstanceOf(User::class)
        ->and($invite->inviter->id)->toBe($inviter->id)
        ->and($inviter->sentEmailInvites)->toHaveCount(1)
        ->and($inviter->sentEmailInvites->first()->id)->toBe($invite->id);
});

test('a user can look up the invite they were referred through', function () {
    $newUser = User::factory()->create();
    $invite = EmailInvite::factory()->create([
        'accepted_at' => now(),
        'accepted_user_id' => $newUser->id,
    ]);

    expect($newUser->acceptedEmailInvite)->toBeInstanceOf(EmailInvite::class)
        ->and($newUser->acceptedEmailInvite->id)->toBe($invite->id);
});
