<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\NotificationDismissalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks that a user has dismissed or read a notification-worthy thing —
 * a pending connection request, an unanswered event invitation, or an
 * event's chat. It only ever answers "has this been dismissed," never
 * "what is this notification" — that's still derived live from the
 * underlying `connections`/`event_invitations`/`messages` tables.
 *
 * @property int $id
 * @property int $user_id
 * @property string $dismissable_type
 * @property int $dismissable_id
 * @property CarbonImmutable $dismissed_at
 */
#[Fillable(['user_id', 'dismissable_type', 'dismissable_id', 'dismissed_at'])]
class NotificationDismissal extends Model
{
    /** @use HasFactory<NotificationDismissalFactory> */
    use HasFactory;

    public const TYPE_CONNECTION_REQUEST = 'connection_request';

    public const TYPE_EVENT_INVITATION = 'event_invitation';

    public const TYPE_EVENT_CHAT = 'event_chat';

    public $timestamps = false;

    /**
     * Record (or refresh) that the given user has dismissed this thing.
     */
    public static function dismiss(User $user, string $type, int $id): void
    {
        self::query()->updateOrCreate(
            ['user_id' => $user->id, 'dismissable_type' => $type, 'dismissable_id' => $id],
            ['dismissed_at' => now()],
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dismissed_at' => 'datetime',
        ];
    }

    /**
     * The user who dismissed this.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
