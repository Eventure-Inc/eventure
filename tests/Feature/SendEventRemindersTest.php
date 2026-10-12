<?php

use App\Console\Commands\SendEventReminders;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use App\Notifications\EventReminderNotification;
use Illuminate\Support\Facades\Notification;

test('a going invitee is reminded once the reminder window arrives', function () {
    Notification::fake();

    $event = Event::factory()->create([
        'starts_at' => now()->addMinutes(30),
        'ends_at' => now()->addMinutes(90),
        'reminder_offset' => 60,
    ]);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(SendEventReminders::class)->handle();

    Notification::assertSentTo($invitee, EventReminderNotification::class);
    expect($event->fresh()->reminder_sent_at)->not->toBeNull();
});

test('the reminder window has not arrived yet', function () {
    Notification::fake();

    $event = Event::factory()->create([
        'starts_at' => now()->addHours(2),
        'ends_at' => now()->addHours(3),
        'reminder_offset' => 60,
    ]);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(SendEventReminders::class)->handle();

    Notification::assertNothingSent();
    expect($event->fresh()->reminder_sent_at)->toBeNull();
});

test('only going invitees are reminded, not invited, declined, waitlisted, or cancelled ones', function () {
    Notification::fake();

    $event = Event::factory()->withCapacity(1)->create([
        'starts_at' => now()->addMinutes(30),
        'ends_at' => now()->addMinutes(90),
        'reminder_offset' => 60,
    ]);
    $going = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $going->id]);
    $invited = User::factory()->create();
    EventInvitation::factory()->create(['event_id' => $event->id, 'user_id' => $invited->id]);
    $declined = User::factory()->create();
    EventInvitation::factory()->declined()->create(['event_id' => $event->id, 'user_id' => $declined->id]);
    $waitlisted = User::factory()->create();
    EventInvitation::factory()->waitlisted(1)->create(['event_id' => $event->id, 'user_id' => $waitlisted->id]);
    $cancelled = User::factory()->create();
    EventInvitation::factory()->cancelled()->create(['event_id' => $event->id, 'user_id' => $cancelled->id]);

    app(SendEventReminders::class)->handle();

    Notification::assertSentTo($going, EventReminderNotification::class);
    Notification::assertNotSentTo($invited, EventReminderNotification::class);
    Notification::assertNotSentTo($declined, EventReminderNotification::class);
    Notification::assertNotSentTo($waitlisted, EventReminderNotification::class);
    Notification::assertNotSentTo($cancelled, EventReminderNotification::class);
});

test('a cancelled event is not reminded', function () {
    Notification::fake();

    $event = Event::factory()->cancelled()->create([
        'starts_at' => now()->addMinutes(30),
        'ends_at' => now()->addMinutes(90),
        'reminder_offset' => 60,
    ]);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(SendEventReminders::class)->handle();

    Notification::assertNothingSent();
});

test('an event that has already ended is not reminded', function () {
    Notification::fake();

    $event = Event::factory()->past()->create(['reminder_offset' => 60]);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(SendEventReminders::class)->handle();

    Notification::assertNothingSent();
});

test('a reminder is not sent twice', function () {
    Notification::fake();

    $event = Event::factory()->create([
        'starts_at' => now()->addMinutes(30),
        'ends_at' => now()->addMinutes(90),
        'reminder_offset' => 60,
    ]);
    $invitee = User::factory()->create();
    EventInvitation::factory()->going()->create(['event_id' => $event->id, 'user_id' => $invitee->id]);

    app(SendEventReminders::class)->handle();
    app(SendEventReminders::class)->handle();

    Notification::assertSentToTimes($invitee, EventReminderNotification::class, 1);
});
