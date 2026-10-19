<?php

namespace App\Models;

use App\Events\BellChanged;
use Carbon\CarbonImmutable;
use Database\Factories\ConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_1_id
 * @property int $user_2_id
 * @property int $requested_by
 * @property string $status
 * @property string|null $source
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $responded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_1_id', 'user_2_id', 'requested_by', 'status', 'source', 'responded_at'])]
class Connection extends Model
{
    /** @use HasFactory<ConnectionFactory> */
    use HasFactory;

    /**
     * A connection request that hasn't been responded to yet.
     */
    public const STATUS_PENDING = 'pending';

    /**
     * A connection request the other party has accepted.
     */
    public const STATUS_ACCEPTED = 'accepted';

    /**
     * Default the status and requested time, and keep the user pair ordered
     * with the smaller id first regardless of the order they were passed in.
     */
    protected static function booted(): void
    {
        static::creating(function (Connection $connection): void {
            $connection->status ??= self::STATUS_PENDING;
            $connection->requested_at ??= now();

            if ($connection->user_1_id > $connection->user_2_id) {
                [$connection->user_1_id, $connection->user_2_id] = [$connection->user_2_id, $connection->user_1_id];
            }
        });

        static::created(fn (Connection $connection) => BellChanged::dispatch($connection->recipientId()));
        static::deleted(fn (Connection $connection) => BellChanged::dispatch($connection->recipientId()));
    }

    /**
     * Order a pair of user ids the way this table stores them: smaller first.
     *
     * @return array{0: int, 1: int}
     */
    public static function pairIds(int $a, int $b): array
    {
        return $a < $b ? [$a, $b] : [$b, $a];
    }

    /**
     * Scope a query to connections that involve the given user, on either side of the pair.
     *
     * @param  Builder<Connection>  $query
     * @return Builder<Connection>
     */
    public function scopeInvolving(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user) {
            $query->where('user_1_id', $user->id)->orWhere('user_2_id', $user->id);
        });
    }

    /**
     * The lower-id user in the pair.
     *
     * @return BelongsTo<User, $this>
     */
    public function userOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_1_id');
    }

    /**
     * The higher-id user in the pair.
     *
     * @return BelongsTo<User, $this>
     */
    public function userTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_2_id');
    }

    /**
     * The user who sent this request.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Whichever side of the pair isn't the given user.
     */
    public function otherUser(User $user): User
    {
        return $this->user_1_id === $user->id ? $this->userTwo : $this->userOne;
    }

    /**
     * The ids of everyone this user has an accepted connection with.
     *
     * @return array<int, int>
     */
    public static function acceptedUserIdsFor(User $user): array
    {
        return self::query()
            ->involving($user)
            ->where('status', self::STATUS_ACCEPTED)
            ->get()
            ->map(fn (Connection $connection) => $connection->otherUser($user)->id)
            ->all();
    }

    /**
     * Pending connection requests directed at this user, not already
     * dismissed — same filter `PeopleController` uses for its own
     * "incoming" list.
     *
     * @return Builder<Connection>
     */
    public static function pendingRequestsFor(User $user): Builder
    {
        $dismissedIds = NotificationDismissal::query()
            ->where('user_id', $user->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_CONNECTION_REQUEST)
            ->pluck('dismissable_id');

        return self::query()
            ->involving($user)
            ->where('status', self::STATUS_PENDING)
            ->where('requested_by', '!=', $user->id)
            ->whereNotIn('id', $dismissedIds);
    }

    /**
     * Whether the given user is one of the two people in this connection.
     */
    public function involvesUser(int $userId): bool
    {
        return $this->user_1_id === $userId || $this->user_2_id === $userId;
    }

    /**
     * The id of whoever this request was sent to: the side of the pair
     * that didn't send it.
     */
    public function recipientId(): int
    {
        return $this->requested_by === $this->user_1_id ? $this->user_2_id : $this->user_1_id;
    }

    /**
     * Whether this connection is still waiting on a response.
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Whether this connection has been accepted.
     */
    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }
}
