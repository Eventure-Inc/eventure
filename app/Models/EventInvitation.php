<?php

namespace App\Models;

use App\Events\BellChanged;
use App\Events\EventChanged;
use Carbon\CarbonImmutable;
use Database\Factories\EventInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $event_id
 * @property int $user_id
 * @property string $status
 * @property int|null $position
 * @property CarbonImmutable $invited_at
 * @property CarbonImmutable|null $responded_at
 */
#[Fillable(['event_id', 'user_id', 'status', 'position', 'responded_at'])]
#[WithoutIncrementing]
#[WithoutTimestamps]
class EventInvitation extends Model
{
    /** @use HasFactory<EventInvitationFactory> */
    use HasFactory;

    /**
     * Invited, but hasn't answered yet.
     */
    public const STATUS_INVITED = 'invited';

    /**
     * Accepted and has a spot.
     */
    public const STATUS_GOING = 'going';

    /**
     * Said they can't go.
     */
    public const STATUS_DECLINED = 'declined';

    /**
     * Accepted after the event filled up, so waiting in line for a spot.
     */
    public const STATUS_WAITLISTED = 'waitlisted';

    /**
     * Accepted earlier, then withdrew.
     */
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Whether this person has a confirmed spot.
     */
    public function isGoing(): bool
    {
        return $this->status === self::STATUS_GOING;
    }

    /**
     * Whether this person is on the waitlist.
     */
    public function isWaitlisted(): bool
    {
        return $this->status === self::STATUS_WAITLISTED;
    }

    /**
     * Default the status and invited time for new invitations.
     */
    protected static function booted(): void
    {
        static::creating(function (EventInvitation $invitation): void {
            $invitation->status ??= self::STATUS_INVITED;
            $invitation->invited_at ??= now();
        });

        static::saved(function (EventInvitation $invitation): void {
            BellChanged::dispatch($invitation->user_id);
            EventChanged::dispatch($invitation->event_id);
        });

        static::deleted(function (EventInvitation $invitation): void {
            BellChanged::dispatch($invitation->user_id);
            EventChanged::dispatch($invitation->event_id);
        });
    }

    /**
     * Find this invitation's row by its event and user, since the table has no id column.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        return $query
            ->where('event_id', $this->getOriginal('event_id'))
            ->where('user_id', $this->getOriginal('user_id'));
    }

    /**
     * Find this invitation's row by its event and user when reloading it.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query): Builder
    {
        return $this->setKeysForSaveQuery($query);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invited_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /**
     * The event this invitation is for.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The user who was invited.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
