<?php

use App\Actions\Connections\RequestConnection;
use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use App\Notifications\EmailInviteNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('the people page renders incoming, outgoing, and accepted connections', function () {
    $user = User::factory()->create();
    $incomingSender = User::factory()->create();
    $outgoingTarget = User::factory()->create();
    $friend = User::factory()->create();

    app(RequestConnection::class)->request($incomingSender, $user);
    app(RequestConnection::class)->request($user, $outgoingTarget);
    app(RequestConnection::class)->request($user, $friend);
    app(RequestConnection::class)->request($friend, $user);

    $this->actingAs($user)
        ->get('/people')
        ->assertInertia(fn (Assert $page) => $page
            ->component('People')
            ->has('incoming', 1)
            ->has('outgoing', 1)
            ->has('connections', 1)
            ->where('counts.connections', 1)
            ->where('counts.incomingRequests', 1)
        );
});

test('adding an existing user by email sends a connection request', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)
        ->post('/connections', ['email' => $target->email])
        ->assertRedirect('/people');

    expect(Connection::query()->involving($user)->count())->toBe(1);
});

test('adding an unregistered email creates and sends an invite', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/connections', ['email' => 'someone@example.com'])
        ->assertRedirect('/people');

    expect(EmailInvite::where('email', 'someone@example.com')->exists())->toBeTrue();
    Notification::assertSentOnDemand(EmailInviteNotification::class);
});

test('adding people by email is rate limited', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/connections', ['email' => "person{$i}@example.com"])->assertRedirect('/people');
    }

    $this->post('/connections', ['email' => 'one-too-many@example.com'])
        ->assertStatus(429);
});

test('only the recipient of a request can accept or decline it', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $stranger = User::factory()->create();

    $connection = app(RequestConnection::class)->request($sender, $recipient);

    $this->actingAs($sender)->post("/connections/{$connection->id}/accept")->assertForbidden();
    $this->actingAs($stranger)->post("/connections/{$connection->id}/accept")->assertForbidden();
    $this->actingAs($recipient)->post("/connections/{$connection->id}/accept")->assertRedirect();

    expect($connection->fresh()->isAccepted())->toBeTrue();
});

test('only the sender of a request can cancel it', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();

    $connection = app(RequestConnection::class)->request($sender, $recipient);

    $this->actingAs($recipient)->delete("/connections/{$connection->id}/cancel")->assertForbidden();
    $this->actingAs($sender)->delete("/connections/{$connection->id}/cancel")->assertRedirect();

    expect(Connection::find($connection->id))->toBeNull();
});

test('only someone in an accepted connection can remove it', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $stranger = User::factory()->create();

    [$userOneId, $userTwoId] = Connection::pairIds($a->id, $b->id);
    $connection = Connection::factory()->accepted()->create([
        'user_1_id' => $userOneId,
        'user_2_id' => $userTwoId,
        'requested_by' => $a->id,
    ]);

    $this->actingAs($stranger)->delete("/connections/{$connection->id}")->assertForbidden();
    $this->actingAs($a)->delete("/connections/{$connection->id}")->assertRedirect();

    expect(Connection::find($connection->id))->toBeNull();
});

test('only the inviter can cancel their own pending email invite', function () {
    $inviter = User::factory()->create();
    $stranger = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    $this->actingAs($stranger)->delete("/email-invites/{$invite->id}")->assertForbidden();
    $this->actingAs($inviter)->delete("/email-invites/{$invite->id}")->assertRedirect();

    expect(EmailInvite::find($invite->id))->toBeNull();
});

test('an already-accepted email invite cannot be cancelled', function () {
    $inviter = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->accepted()->create();

    $this->actingAs($inviter)->delete("/email-invites/{$invite->id}")->assertForbidden();

    expect(EmailInvite::find($invite->id))->not->toBeNull();
});
