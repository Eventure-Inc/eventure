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
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $host_id
 * @property string $name
 * @property string|null $description
 * @property string $location
 * @property string $location_type
 * @property string|null $place_id
 * @property string|null $formatted_address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $cover_image_path
 * @property string|null $cover_preset
 * @property string|null $theme
 * @property string|null $background_image_path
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
#[Fillable(['host_id', 'name', 'description', 'location', 'location_type', 'place_id', 'formatted_address', 'latitude', 'longitude', 'cover_image_path', 'cover_preset', 'theme', 'background_image_path', 'starts_at', 'ends_at', 'capacity', 'reminder_offset', 'cancelled_at'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * A venue the host picked from Google Places (via the AI planner).
     */
    public const string LOCATION_GOOGLE_PLACE = 'google_place';

    /**
     * An address typed (and usually autocompleted) by the host.
     */
    public const string LOCATION_ADDRESS = 'address';

    /**
     * A private label such as "Tyler's House": shown exactly as typed,
     * never geocoded, mapped, or linked to directions.
     */
    public const string LOCATION_CUSTOM = 'custom';

    /**
     * @var list<string>
     */
    public const array LOCATION_TYPES = [self::LOCATION_GOOGLE_PLACE, self::LOCATION_ADDRESS, self::LOCATION_CUSTOM];

    /**
     * Folder (on the public disk) for AI-generated covers not yet attached
     * to an event; each host has their own subfolder.
     */
    public const string AI_COVER_DRAFTS_DIRECTORY = 'event-covers/ai-drafts';

    /**
     * The ready-made cover photos in public/images/event-covers, by key.
     *
     * @var array<string, string>
     */
    public const array COVER_PRESETS = [
        'gathering' => 'Get-together',
        'dinner' => 'Food & drinks',
        'party' => 'Party',
        'concert' => 'Live music',
        'sports' => 'Sports',
        'meeting' => 'Meeting',
    ];

    /**
     * The cover used when a host neither uploads a photo nor picks a preset.
     */
    public const string DEFAULT_COVER_PRESET = 'gathering';

    /**
     * The presets a host can choose from when creating an event.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function coverPresetOptions(): array
    {
        return array_map(
            fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'url' => self::coverPresetUrl($key)],
            array_keys(self::COVER_PRESETS),
            self::COVER_PRESETS,
        );
    }

    /**
     * The picture to show for this event: its uploaded photo, else its
     * chosen preset, else the default preset.
     */
    public function coverUrl(): string
    {
        if ($this->cover_image_path !== null) {
            return Storage::disk('public')->url($this->cover_image_path);
        }

        return self::coverPresetUrl($this->cover_preset ?? self::DEFAULT_COVER_PRESET);
    }

    /**
     * The AI-painted backdrop behind this event's page, once it's ready.
     */
    public function backgroundUrl(): ?string
    {
        return $this->background_image_path === null
            ? null
            : Storage::disk('public')->url($this->background_image_path);
    }

    private static function coverPresetUrl(string $key): string
    {
        return asset("images/event-covers/{$key}.jpg");
    }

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
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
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
