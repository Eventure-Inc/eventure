<?php

use App\Models\User;

test('a non-admin cannot start impersonating anyone', function () {
    $actor = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($actor)
        ->post("/admin/users/{$target->id}/impersonate")
        ->assertForbidden();
});

test('an admin cannot impersonate another admin', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post("/admin/users/{$otherAdmin->id}/impersonate")
        ->assertForbidden();
});

test('an admin cannot impersonate themselves', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post("/admin/users/{$admin->id}/impersonate")
        ->assertForbidden();
});

test('an admin can impersonate a non-admin user', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->post("/admin/users/{$target->id}/impersonate")
        ->assertRedirect('/');

    expect(auth()->id())->toBe($target->id)
        ->and(session('impersonator_id'))->toBe($admin->id);
});

test('stopping without an active impersonation is forbidden', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete('/impersonation')
        ->assertForbidden();
});

test('an admin can start then stop impersonating, reverting to their own account', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate");

    expect(auth()->id())->toBe($target->id);

    $this->delete('/impersonation')->assertRedirect('/admin/users');

    expect(auth()->id())->toBe($admin->id)
        ->and(session()->has('impersonator_id'))->toBeFalse();
});
