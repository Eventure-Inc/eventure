<?php

use App\Models\User;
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
