<?php

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Contracts\Broadcasting\Broadcaster;

/**
 * Tests the event.{event} channel authorization callback registered in
 * routes/channels.php directly against the real registered closure,
 * rather than through the /broadcasting/auth HTTP endpoint: this app's
 * test environment deliberately uses the "null" broadcast driver (see
 * phpunit.xml and Laravel's own docs on disabling broadcasting during
 * testing), whose auth() is a no-op — so hitting that endpoint in tests
 * can't actually exercise channel authorization regardless of driver.
 */
function eventChannelAuthorizes(User $user, Event $event): bool
{
    $callback = app(Broadcaster::class)->getChannels()->get('event.{event}');

    return (bool) $callback($user, $event);
}

test('the channel is registered', function () {
    expect(app(Broadcaster::class)->getChannels()->has('event.{event}'))->toBeTrue();
});

test('the host can authorize the event chat channel', function () {
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    expect(eventChannelAuthorizes($host, $event))->toBeTrue();
});

test('an invited, declined, or cancelled invitee can authorize the event chat channel', function () {
    $invited = EventInvitation::factory()->create();
    $declined = EventInvitation::factory()->declined()->create();
    $cancelled = EventInvitation::factory()->cancelled()->create();

    foreach ([$invited, $declined, $cancelled] as $invitation) {
        expect(eventChannelAuthorizes($invitation->user, $invitation->event))->toBeTrue();
    }
});

test('an uninvited stranger cannot authorize the event chat channel', function () {
    $event = Event::factory()->create();
    $stranger = User::factory()->create();

    expect(eventChannelAuthorizes($stranger, $event))->toBeFalse();
});
