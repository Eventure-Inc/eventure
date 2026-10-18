<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $event_id
 * @property int|null $user_id
 * @property string $body
 * @property string $type
 * @property CarbonImmutable $created_at
 */
#[Fillable(['event_id', 'user_id', 'body', 'type'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Messages are never edited, so the table has no updated_at column.
     */
    public const UPDATED_AT = null;

    /**
     * A message written by a person.
     */
    public const TYPE_USER = 'user';

    /**
     * An automatic message from the app, such as "Jason joined."
     */
    public const TYPE_SYSTEM = 'system';

    /**
     * Whether the app posted this message rather than a person.
     */
    public function isSystem(): bool
    {
        return $this->type === self::TYPE_SYSTEM;
    }

    /**
     * The event this message is for.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The user who was messaged.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Serialize this message the same way for every viewer — both the
     * initial page-load batch and the live broadcast payload use this, so
     * the two can never drift. Not viewer-specific: unlike a single HTTP
     * response, a broadcast payload is shared by every subscriber at once,
     * so there's no per-viewer timezone to apply here. That's fine —
     * `shortTime()`/`formatDateRange()` in events/Show.vue already render
     * via `new Date(iso).toLocaleTimeString(undefined, ...)`, which uses
     * the browser's own local timezone regardless of what offset the ISO
     * string carries.
     *
     * @return array{id: int, type: string, body: string, createdAt: string, userId: int|null, userName: string|null}
     */
    public function toChatArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'body' => $this->body,
            'createdAt' => $this->created_at->toIso8601String(),
            'userId' => $this->user_id,
            'userName' => $this->user === null
                ? null
                : "{$this->user->first_name} ".substr($this->user->last_name, 0, 1).'.',
        ];
    }
}
