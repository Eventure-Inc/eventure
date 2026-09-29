<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'first_name' => 'Omar',
            'last_name' => 'Alhallak',
            'email' => 'omar@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'first_name' => 'Drew',
            'last_name' => 'Conner',
            'email' => 'drew@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'first_name' => 'Ethan',
            'last_name' => 'Hunt',
            'email' => 'ethan@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'first_name' => 'Tyler',
            'last_name' => 'Judd',
            'email' => 'tyler@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'first_name' => 'Grace',
            'last_name' => 'LaBelle',
            'email' => 'grace@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'first_name' => 'Jason',
            'last_name' => 'Rogers',
            'email' => 'jason@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('abc123'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);
    }
}
