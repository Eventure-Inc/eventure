<?php

namespace App\Models;

use App\Events\BellChanged;
use App\Events\EventChanged;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
 * @property string|null $latest_message_at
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

    /**
     * Active events this user has an unanswered invitation to, not
     * already dismissed — same filter `HomeController` uses for its own
     * "awaiting reply" list.
     *
     * @return Builder<Event>
     */
    public static function awaitingReplyFor(User $user): Builder
    {
        $dismissedEventIds = NotificationDismissal::query()
            ->where('user_id', $user->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_EVENT_INVITATION)
            ->pluck('dismissable_id');

        return self::query()
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', now())
            ->whereHas('invitations', fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->where('status', EventInvitation::STATUS_INVITED))
            ->whereNotIn('id', $dismissedEventIds);
    }

    /**
     * When an event is cancelled, its pending invitations drop out of
     * every invitee's bell, so ping them. Every update also pings the
     * event's page, so anyone viewing it reloads the new details.
     */
    protected static function booted(): void
    {
        static::updated(function (Event $event): void {
            EventChanged::dispatch($event->id);

            if (! $event->wasChanged('cancelled_at') || $event->cancelled_at === null) {
                return;
            }

            $event->invitations()
                ->pluck('user_id')
                ->each(fn (int $userId) => BellChanged::dispatch($userId));
        });
    }

    /**
     * Events this user is actively involved in (host, or invited/going/
     * waitlisted) whose chat has a user message newer than this user's
     * last read/dismissed marker for it.
     *
     * @return array<int, Event>
     */
    public static function unreadChatsFor(User $user): array
    {
        $candidates = self::query()
            ->where(fn (Builder $query) => $query
                ->where('host_id', $user->id)
                ->orWhereHas('invitations', fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->whereIn('status', [
                        EventInvitation::STATUS_INVITED,
                        EventInvitation::STATUS_GOING,
                        EventInvitation::STATUS_WAITLISTED,
                    ])))
            ->withMax(['messages as latest_message_at' => fn (Builder $query) => $query
                ->where('type', Message::TYPE_USER)], 'created_at')
            ->get(['id', 'name', 'latest_message_at']);

        if ($candidates->isEmpty()) {
            return [];
        }

        $dismissed = NotificationDismissal::query()
            ->where('user_id', $user->id)
            ->where('dismissable_type', NotificationDismissal::TYPE_EVENT_CHAT)
            ->whereIn('dismissable_id', $candidates->pluck('id'))
            ->get()
            ->keyBy('dismissable_id');

        return $candidates->filter(function (Event $event) use ($dismissed) {
            if ($event->latest_message_at === null) {
                return false;
            }

            $lastRead = $dismissed->get($event->id)?->dismissed_at;

            return $lastRead === null || CarbonImmutable::parse($event->latest_message_at)->gt($lastRead);
        })->values()->all();
    }
}
