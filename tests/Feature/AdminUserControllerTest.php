<?php

use App\Models\Event;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to the login page', function () {
    $this->get('/admin/users')->assertRedirect('/login');
});

test('a non-admin user gets a 403', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/users')->assertForbidden();
});

test('an admin can see the paginated user list', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(30)->create();

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('users.data', 25)
            ->where('users.total', 31)
            ->where('users.last_page', 2));
});

test('search narrows the list to matching name or email', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['first_name' => 'Zendaya', 'last_name' => 'Smith', 'email' => 'z@example.com']);
    User::factory()->create(['first_name' => 'Other', 'last_name' => 'Person', 'email' => 'other@example.com']);

    $this->actingAs($admin)
        ->get('/admin/users?search=zendaya')
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.firstName', 'Zendaya'));
});

test('sort and direction change the ordering', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['first_name' => 'Aaron']);
    User::factory()->create(['first_name' => 'Zed']);

    $this->actingAs($admin)
        ->get('/admin/users?sort=first_name&direction=desc')
        ->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.firstName', 'Zed'));
});

test('an unknown sort column falls back to first_name instead of erroring', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/users?sort=password&direction=asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'first_name'));
});

test('guests cannot update a user', function () {
    $user = User::factory()->create();

    $this->patch("/admin/users/{$user->id}", [])->assertRedirect('/login');
});

test('a non-admin cannot update a user', function () {
    $actor = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($actor)->patch("/admin/users/{$target->id}", [])->assertForbidden();
});

test('an admin can update another user\'s details', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['first_name' => 'Old', 'email_verified_at' => null]);

    $this->actingAs($admin)
        ->from('/admin/users')
        ->patch("/admin/users/{$target->id}", [
            'first_name' => 'New',
            'last_name' => $target->last_name,
            'display_name' => null,
            'email' => $target->email,
            'phone_number' => null,
            'timezone' => 'America/Detroit',
            'is_admin' => true,
            'email_verified' => true,
        ])
        ->assertRedirect('/admin/users');

    $target->refresh();

    expect($target->first_name)->toBe('New')
        ->and($target->is_admin)->toBeTrue()
        ->and($target->email_verified_at)->not->toBeNull();
});

test('turning off email_verified clears email_verified_at', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($admin)->patch("/admin/users/{$target->id}", [
        'first_name' => $target->first_name,
        'last_name' => $target->last_name,
        'display_name' => null,
        'email' => $target->email,
        'phone_number' => null,
        'timezone' => $target->timezone,
        'is_admin' => false,
        'email_verified' => false,
    ]);

    expect($target->refresh()->email_verified_at)->toBeNull();
});

test('an admin cannot remove their own admin access', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from('/admin/users')
        ->patch("/admin/users/{$admin->id}", [
            'first_name' => $admin->first_name,
            'last_name' => $admin->last_name,
            'display_name' => null,
            'email' => $admin->email,
            'phone_number' => null,
            'timezone' => $admin->timezone,
            'is_admin' => false,
            'email_verified' => true,
        ])
        ->assertSessionHasErrors('is_admin');

    expect($admin->refresh()->is_admin)->toBeTrue();
});

test('guests cannot create a user', function () {
    $this->post('/admin/users', [])->assertRedirect('/login');
});

test('a non-admin cannot create a user', function () {
    $actor = User::factory()->create();

    $this->actingAs($actor)->post('/admin/users', [])->assertForbidden();
});

test('an admin can create a user', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from('/admin/users')
        ->post('/admin/users', [
            'first_name' => 'New',
            'last_name' => 'Person',
            'display_name' => null,
            'email' => 'new.person@example.com',
            'phone_number' => null,
            'timezone' => 'America/Detroit',
            'password' => 'Valid-Pass-123!',
            'password_confirmation' => 'Valid-Pass-123!',
            'is_admin' => true,
            'email_verified' => true,
        ])
        ->assertRedirect('/admin/users');

    $created = User::where('email', 'new.person@example.com')->first();

    expect($created)->not->toBeNull()
        ->and($created->first_name)->toBe('New')
        ->and($created->is_admin)->toBeTrue()
        ->and($created->email_verified_at)->not->toBeNull();
});

test('creating a user with an email already in use is rejected', function () {
    $admin = User::factory()->admin()->create();
    $existing = User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($admin)
        ->post('/admin/users', [
            'first_name' => 'New',
            'last_name' => 'Person',
            'display_name' => null,
            'email' => $existing->email,
            'phone_number' => null,
            'timezone' => 'America/Detroit',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_admin' => false,
            'email_verified' => false,
        ])
        ->assertSessionHasErrors('email');
});

test('creating a user with mismatched password confirmation is rejected', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/admin/users', [
            'first_name' => 'New',
            'last_name' => 'Person',
            'display_name' => null,
            'email' => 'new.person@example.com',
            'phone_number' => null,
            'timezone' => 'America/Detroit',
            'password' => 'password123',
            'password_confirmation' => 'different',
            'is_admin' => false,
            'email_verified' => false,
        ])
        ->assertSessionHasErrors('password');

    expect(User::where('email', 'new.person@example.com')->exists())->toBeFalse();
});

test('guests cannot delete a user', function () {
    $user = User::factory()->create();

    $this->delete("/admin/users/{$user->id}")->assertRedirect('/login');
});

test('a non-admin cannot delete a user', function () {
    $actor = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($actor)->delete("/admin/users/{$target->id}")->assertForbidden();
});

test('an admin can delete a non-admin user', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->from('/admin/users')
        ->delete("/admin/users/{$target->id}")
        ->assertRedirect('/admin/users');

    expect(User::find($target->id))->toBeNull();
});

test('a deleted user is emailed that their account was deleted', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['first_name' => 'Grace', 'email' => 'grace@example.com']);

    $this->actingAs($admin)->delete("/admin/users/{$target->id}");

    Notification::assertSentOnDemand(
        AccountDeletedNotification::class,
        fn (AccountDeletedNotification $notification, array $channels, object $notifiable) => $notifiable->routes['mail'] === 'grace@example.com'
            && $notification->firstName === 'Grace',
    );
});

test('an admin cannot delete another admin', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete("/admin/users/{$otherAdmin->id}")
        ->assertForbidden();

    expect(User::find($otherAdmin->id))->not->toBeNull();
    Notification::assertNothingSent();
});

test('an admin cannot delete themselves', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete("/admin/users/{$admin->id}")
        ->assertForbidden();

    expect(User::find($admin->id))->not->toBeNull();
});

test('deleting a user also deletes the events they host', function () {
    $admin = User::factory()->admin()->create();
    $host = User::factory()->create();
    $event = Event::factory()->create(['host_id' => $host->id]);

    $this->actingAs($admin)->delete("/admin/users/{$host->id}");

    expect(Event::find($event->id))->toBeNull();
});

test('updating to an email already in use is rejected', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $other = User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($admin)
        ->patch("/admin/users/{$target->id}", [
            'first_name' => $target->first_name,
            'last_name' => $target->last_name,
            'display_name' => null,
            'email' => $other->email,
            'phone_number' => null,
            'timezone' => $target->timezone,
            'is_admin' => false,
            'email_verified' => true,
        ])
        ->assertSessionHasErrors('email');
});
