<?php

use App\Models\User;
use App\Notifications\AccountLockedNotification;
use App\Notifications\AccountUnlockedNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

const LOCKED_MESSAGE = 'This account has been locked. Contact an administrator for help.';

/**
 * A failed login attempt for the given email.
 *
 * @return array{email: string, password: string}
 */
function wrongPasswordFor(User $user): array
{
    return ['email' => $user->email, 'password' => 'not-the-password'];
}

// --- Login rate limits ---

test('a sixth login attempt within five minutes is refused, then allowed after five minutes', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', wrongPasswordFor($user))->assertRedirect();
    }

    $this->post('/login', wrongPasswordFor($user))->assertTooManyRequests();

    $this->travel(5)->minutes();

    $this->post('/login', wrongPasswordFor($user))->assertRedirect();
});

test('an account allows 20 attempts an hour in total, however many places they come from', function () {
    $user = User::factory()->create();

    foreach (range(1, 20) as $machine) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$machine}"])
            ->post('/login', wrongPasswordFor($user))
            ->assertRedirect();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
        ->post('/login', wrongPasswordFor($user))
        ->assertTooManyRequests();
});

// --- Logging in to a locked account ---

test('a locked account with the right password is refused with the lock message', function () {
    $user = User::factory()->locked()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => LOCKED_MESSAGE]);

    $this->assertGuest();
});

test('a locked account with the wrong password only sees the usual message', function () {
    $user = User::factory()->locked()->create();

    $this->post('/login', wrongPasswordFor($user))
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);
});

// --- Admins locking and unlocking ---

test('an admin can lock a user, who is emailed once even if locked twice', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)->post("/admin/users/{$user->id}/lock")->assertRedirect();
    $this->actingAs($admin)->post("/admin/users/{$user->id}/lock");

    expect($user->fresh()->isLocked())->toBeTrue();
    Notification::assertSentToTimes($user, AccountLockedNotification::class, 1);
});

test('an admin can unlock a user, who is emailed once even if unlocked twice', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $user = User::factory()->locked()->create();

    $this->actingAs($admin)->delete("/admin/users/{$user->id}/lock")->assertRedirect();
    $this->actingAs($admin)->delete("/admin/users/{$user->id}/lock");

    expect($user->fresh()->isLocked())->toBeFalse();
    Notification::assertSentToTimes($user, AccountUnlockedNotification::class, 1);
});

test('admins cannot lock other admins or themselves', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin)->post("/admin/users/{$otherAdmin->id}/lock")->assertForbidden();
    $this->actingAs($admin)->post("/admin/users/{$admin->id}/lock")->assertForbidden();

    expect($otherAdmin->fresh()->isLocked())->toBeFalse()
        ->and($admin->fresh()->isLocked())->toBeFalse();
});

test('a user who is not an admin cannot lock anyone', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($user)->post("/admin/users/{$target->id}/lock")->assertForbidden();

    expect($target->fresh()->isLocked())->toBeFalse();
});

test('the admin user list says who is locked', function () {
    $admin = User::factory()->admin()->create();
    $locked = User::factory()->locked()->create();

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertInertia(fn (Assert $page) => $page->where('users.data', fn ($users) => collect($users)
            ->firstWhere('id', $locked->id)['isLocked'] === true));
});

// --- Signing out a locked user who is already logged in ---

test('a locked user who is already logged in is signed out with the lock message', function () {
    $user = User::factory()->locked()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => LOCKED_MESSAGE]);

    $this->assertGuest();
});

test('an admin impersonating a locked user is not signed out', function () {
    $admin = User::factory()->admin()->create();
    $locked = User::factory()->locked()->create();

    $this->actingAs($locked)
        ->withSession(['impersonator_id' => $admin->id])
        ->get('/')
        ->assertOk();
});
