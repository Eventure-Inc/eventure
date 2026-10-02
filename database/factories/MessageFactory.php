<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
            'type' => Message::TYPE_USER,
        ];
    }

    /**
     * An automatic message from the app, which has no author.
     */
    public function system(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'type' => Message::TYPE_SYSTEM,
        ]);
    }
}
