<?php

namespace Database\Factories;

use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailInvite>
 */
class EmailInviteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inviter_id' => User::factory(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    /**
     * Indicate that the invite has already been accepted.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'accepted_at' => now(),
            'accepted_user_id' => User::factory(),
        ]);
    }

    /**
     * Indicate that the invite's referral link has expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'sent_at' => now()->subDays(EmailInvite::EXPIRY_DAYS + 1),
            'expires_at' => now()->subDay(),
        ]);
    }
}
