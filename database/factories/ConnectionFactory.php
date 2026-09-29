<?php

namespace Database\Factories;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Connection>
 */
class ConnectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Created eagerly (rather than passed as nested factories) so that
        // `requested_by` can reference the same user as `user_1_id`.
        $userOneId = User::factory()->create()->id;

        return [
            'user_1_id' => $userOneId,
            'user_2_id' => User::factory(),
            'requested_by' => $userOneId,
        ];
    }

    /**
     * Indicate that the connection has already been accepted.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Connection::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);
    }

    /**
     * Indicate which user sent the request, for testing incoming vs. outgoing requests.
     */
    public function requestedBy(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'requested_by' => $user->id,
        ]);
    }
}
