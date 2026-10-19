<?php

use App\Actions\Connections\AcceptConnectionRequest;
use App\Actions\Connections\CancelConnectionRequest;
use App\Actions\Connections\CancelEmailInvite;
use App\Actions\Connections\CompleteEmailInviteSignup;
use App\Actions\Connections\DeclineConnectionRequest;
use App\Actions\Connections\RemoveConnection;
use App\Actions\Connections\RequestConnection;
use App\Actions\Connections\SendConnectionRequestByEmail;
use App\Models\Connection;
use App\Models\EmailInvite;
use App\Models\User;
use App\Notifications\ConnectionAcceptedNotification;
use App\Notifications\ConnectionRequestNotification;
use App\Notifications\EmailInviteNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('pairIds always orders the smaller id first', function () {
    expect(Connection::pairIds(5, 2))->toBe([2, 5])
        ->and(Connection::pairIds(2, 5))->toBe([2, 5]);
});

test('a connection created with the ids backwards is stored with the smaller id first', function () {
    $lower = User::factory()->create();
    $higher = User::factory()->create();

    $connection = Connection::create([
        'user_1_id' => $higher->id,
        'user_2_id' => $lower->id,
        'requested_by' => $higher->id,
    ]);

    expect($connection->user_1_id)->toBe(min($lower->id, $higher->id))
        ->and($connection->user_2_id)->toBe(max($lower->id, $higher->id));
});

test('otherUser and involvesUser identify the two people in a connection', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $stranger = User::factory()->create();

    $connection = Connection::factory()->create(['user_1_id' => $a->id, 'user_2_id' => $b->id]);

    expect($connection->otherUser($a)->id)->toBe($b->id)
        ->and($connection->otherUser($b)->id)->toBe($a->id)
        ->and($connection->involvesUser($a->id))->toBeTrue()
        ->and($connection->involvesUser($stranger->id))->toBeFalse();
});

test('a new connection is pending, and accepting or responding flips the status', function () {
    $connection = Connection::factory()->create();

    expect($connection->isPending())->toBeTrue()
        ->and($connection->isAccepted())->toBeFalse();

    app(AcceptConnectionRequest::class)->accept($connection);

    expect($connection->fresh()->isAccepted())->toBeTrue()
        ->and($connection->fresh()->responded_at)->not->toBeNull();
});

test('declining, cancelling, and removing a connection all delete the row', function (string $action, string $method) {
    $connection = Connection::factory()->create();

    app($action)->{$method}($connection);

    expect(Connection::find($connection->id))->toBeNull();
})->with([
    ['action' => DeclineConnectionRequest::class, 'method' => 'decline'],
    ['action' => CancelConnectionRequest::class, 'method' => 'cancel'],
    ['action' => RemoveConnection::class, 'method' => 'remove'],
]);

test('requesting a connection with yourself is rejected', function () {
    $user = User::factory()->create();

    app(RequestConnection::class)->request($user, $user);
})->throws(ValidationException::class);

test('requesting a connection that does not exist yet creates a pending one', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $connection = app(RequestConnection::class)->request($a, $b, source: 'email');

    expect($connection->isPending())->toBeTrue()
        ->and($connection->requested_by)->toBe($a->id)
        ->and($connection->source)->toBe('email')
        ->and($connection->involvesUser($a->id))->toBeTrue()
        ->and($connection->involvesUser($b->id))->toBeTrue();
});

test('a new connection request notifies the recipient', function () {
    Notification::fake();

    $a = User::factory()->create();
    $b = User::factory()->create();

    app(RequestConnection::class)->request($a, $b);

    Notification::assertSentTo($b, ConnectionRequestNotification::class);
    Notification::assertNotSentTo($a, ConnectionRequestNotification::class);
});

test('requesting again in the same direction is idempotent', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    app(RequestConnection::class)->request($a, $b);
    app(RequestConnection::class)->request($a, $b);

    expect(Connection::query()->involving($a)->count())->toBe(1);
});

test('requesting again in the same direction does not notify twice', function () {
    Notification::fake();

    $a = User::factory()->create();
    $b = User::factory()->create();

    app(RequestConnection::class)->request($a, $b);
    app(RequestConnection::class)->request($a, $b);

    Notification::assertSentToTimes($b, ConnectionRequestNotification::class, 1);
});

test('a request from the other party is treated as an acceptance, and does not notify', function () {
    Notification::fake();

    $a = User::factory()->create();
    $b = User::factory()->create();

    app(RequestConnection::class)->request($a, $b);
    $connection = app(RequestConnection::class)->request($b, $a);

    expect($connection->isAccepted())->toBeTrue()
        ->and(Connection::query()->involving($a)->count())->toBe(1);

    Notification::assertSentToTimes($b, ConnectionRequestNotification::class, 1);
    Notification::assertNotSentTo($a, ConnectionRequestNotification::class);
});

test('requesting an already-accepted connection is a no-op, and does not notify', function () {
    Notification::fake();

    $a = User::factory()->create();
    $b = User::factory()->create();

    $connection = Connection::factory()->accepted()->create(['user_1_id' => $a->id, 'user_2_id' => $b->id]);
    $respondedAt = $connection->responded_at;

    app(RequestConnection::class)->request($a, $b);

    expect($connection->fresh()->responded_at)->toEqual($respondedAt);

    Notification::assertNothingSent();
});

test('sending a connection request by email requires a valid email', function () {
    $sender = User::factory()->create();

    app(SendConnectionRequestByEmail::class)->send($sender, ['email' => 'not-an-email']);
})->throws(ValidationException::class);

test('sending a connection request to yourself by email is rejected', function () {
    $sender = User::factory()->create();

    app(SendConnectionRequestByEmail::class)->send($sender, ['email' => $sender->email]);
})->throws(ValidationException::class);

test('adding an existing user by email sends a connection request and notifies them', function () {
    Notification::fake();

    $sender = User::factory()->create();
    $target = User::factory()->create();

    $result = app(SendConnectionRequestByEmail::class)->send($sender, ['email' => $target->email]);

    expect($result)->toBeInstanceOf(Connection::class)
        ->and($result->requested_by)->toBe($sender->id)
        ->and($result->source)->toBe('email');

    Notification::assertSentTo($target, ConnectionRequestNotification::class);
});

test('adding an unregistered email creates and sends an email invite', function () {
    Notification::fake();

    $sender = User::factory()->create();

    $result = app(SendConnectionRequestByEmail::class)->send($sender, ['email' => 'new-person@example.com']);

    expect($result)->toBeInstanceOf(EmailInvite::class)
        ->and($result->inviter_id)->toBe($sender->id)
        ->and($result->email)->toBe('new-person@example.com');

    Notification::assertSentOnDemand(EmailInviteNotification::class);
});

test('cancelling an email invite deletes it', function () {
    $invite = EmailInvite::factory()->create();

    app(CancelEmailInvite::class)->cancel($invite);

    expect(EmailInvite::find($invite->id))->toBeNull();
});

test('completing an email invite signup connects the new user to the inviter', function () {
    $inviter = User::factory()->create();
    $newUser = User::factory()->create();
    $invite = EmailInvite::factory()->for($inviter, 'inviter')->create();

    app(CompleteEmailInviteSignup::class)->complete($invite, $newUser);

    expect($invite->fresh()->isAccepted())->toBeTrue()
        ->and($invite->fresh()->accepted_user_id)->toBe($newUser->id);

    $connection = Connection::query()->involving($newUser)->sole();

    expect($connection->requested_by)->toBe($inviter->id)
        ->and($connection->source)->toBe('email_invite')
        ->and($connection->involvesUser($inviter->id))->toBeTrue();
});

// --- Notifying the requester when their request is accepted ---

test('accepting a request notifies the requester in their bell', function () {
    $requester = User::factory()->create();
    $recipient = User::factory()->create(['first_name' => 'Jason', 'last_name' => 'Rogers']);
    $connection = Connection::create([
        'user_1_id' => $requester->id,
        'user_2_id' => $recipient->id,
        'requested_by' => $requester->id,
    ]);

    $this->actingAs($recipient)->post("/connections/{$connection->id}/accept");

    $notification = $requester->unreadNotifications()->sole();

    expect($notification->type)->toBe(ConnectionAcceptedNotification::class)
        ->and($notification->data['message'])->toBe('Jason Rogers accepted your connection request')
        ->and($notification->data['url'])->toBe('/people');
});

test('the accepted notification links to the People page from the bell', function () {
    $requester = User::factory()->create();
    $requester->notify(new ConnectionAcceptedNotification(User::factory()->create()));

    $this->actingAs($requester)
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('notifications.dropdown', fn (Assert $reload) => $reload
                ->where('notifications.dropdown.activity.0.url', '/people')));
});

test('accepting twice only notifies the requester once', function () {
    $requester = User::factory()->create();
    $recipient = User::factory()->create();
    $connection = Connection::create([
        'user_1_id' => $requester->id,
        'user_2_id' => $recipient->id,
        'requested_by' => $requester->id,
    ]);

    $first = app(AcceptConnectionRequest::class)->accept($connection);
    $second = app(AcceptConnectionRequest::class)->accept($connection);

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and($requester->unreadNotifications()->count())->toBe(1);
});

test('declining a request does not notify the requester', function () {
    $requester = User::factory()->create();
    $recipient = User::factory()->create();
    $connection = Connection::create([
        'user_1_id' => $requester->id,
        'user_2_id' => $recipient->id,
        'requested_by' => $requester->id,
    ]);

    $this->actingAs($recipient)->post("/connections/{$connection->id}/decline");

    expect($requester->unreadNotifications()->count())->toBe(0);
});

test('requesting someone who already asked you accepts their request and notifies them', function () {
    $grace = User::factory()->create();
    $jason = User::factory()->create(['first_name' => 'Jason', 'last_name' => 'Rogers']);
    Connection::create([
        'user_1_id' => $grace->id,
        'user_2_id' => $jason->id,
        'requested_by' => $grace->id,
    ]);

    app(RequestConnection::class)->request($jason, $grace);

    expect($grace->unreadNotifications()->sole()->data['message'])
        ->toBe('Jason Rogers accepted your connection request');
});
