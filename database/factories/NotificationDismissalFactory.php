<?php

namespace Database\Factories;

use App\Models\NotificationDismissal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationDismissal>
 */
class NotificationDismissalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'dismissable_type' => NotificationDismissal::TYPE_CONNECTION_REQUEST,
            'dismissable_id' => fake()->randomNumber(),
            'dismissed_at' => now(),
        ];
    }
}
