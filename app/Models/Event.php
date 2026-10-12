<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $host_id
 * @property string $name
 * @property string|null $description
 * @property string $location
 * @property string|null $place_id
 * @property string|null $formatted_address
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int|null $capacity
 * @property int $going_count
 * @property int $reminder_offset
 * @property CarbonImmutable|null $reminder_sent_at
 * @property CarbonImmutable|null $details_updated_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['host_id', 'name', 'description', 'location', 'place_id', 'formatted_address', 'starts_at', 'ends_at', 'capacity', 'reminder_offset', 'cancelled_at'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'details_updated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * The user hosting this event.
     *
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /**
     * Every invitation sent for this event.
     *
     * @return HasMany<EventInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    /**
     * The users invited to this event, with their invitation details on ->pivot.
     *
     * @return BelongsToMany<User, $this>
     */
    public function invitees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_invitations')
            ->withPivot('status', 'position', 'invited_at', 'responded_at');
    }

    /**
     * The chat messages posted in this event.
     *
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
