<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventInvitation>
 */
class EventInvitationFactory extends Factory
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
        ];
    }

    /**
     * The invitee accepted and has a spot.
     */
    public function going(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EventInvitation::STATUS_GOING,
            'responded_at' => now(),
        ]);
    }

    /**
     * The invitee said they can't go.
     */
    public function declined(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EventInvitation::STATUS_DECLINED,
            'responded_at' => now(),
        ]);
    }

    /**
     * The invitee accepted after the event filled up, so is waiting in line.
     */
    public function waitlisted(int $position): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EventInvitation::STATUS_WAITLISTED,
            'position' => $position,
            'responded_at' => now(),
        ]);
    }

    /**
     * The invitee accepted earlier, then withdrew.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EventInvitation::STATUS_CANCELLED,
            'responded_at' => now(),
        ]);
    }
}
