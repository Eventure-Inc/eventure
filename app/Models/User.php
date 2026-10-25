<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $display_name
 * @property string $email
 * @property string|null $phone_number
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $timezone
 * @property string $invite_token
 * @property string $calendar_feed_token
 * @property bool $is_admin
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $locked_at
 */
#[Fillable(['first_name', 'last_name', 'display_name', 'email', 'password', 'timezone', 'phone_number'])]
#[Hidden(['password', 'remember_token', 'invite_token', 'calendar_feed_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Fill in the timezone and personal invite token for new users.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->timezone ??= config('app.timezone');
            $user->invite_token ??= static::generateInviteToken();
            $user->calendar_feed_token ??= static::generateCalendarFeedToken();
        });
    }

    /**
     * Generate a random token for a user's personal invite link.
     */
    public static function generateInviteToken(): string
    {
        return Str::random(32);
    }

    /**
     * Generate a random token for a user's personal calendar export feed.
     */
    public static function generateCalendarFeedToken(): string
    {
        return Str::random(32);
    }

    /**
     * The email invites this user has sent to people without accounts.
     *
     * @return HasMany<EmailInvite, $this>
     */
    public function sentEmailInvites(): HasMany
    {
        return $this->hasMany(EmailInvite::class, 'inviter_id');
    }

    /**
     * The email invite this user signed up through, if they were referred.
     *
     * @return HasOne<EmailInvite, $this>
     */
    public function acceptedEmailInvite(): HasOne
    {
        return $this->hasOne(EmailInvite::class, 'accepted_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * The events this user is hosting.
     *
     * @return HasMany<Event, $this>
     */
    public function hostedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'host_id');
    }

    /**
     * The invitations this user has received to other people's events.
     *
     * @return HasMany<EventInvitation, $this>
     */
    public function eventInvitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    /**
     * The events this user has been invited to, with their invitation details on ->pivot.
     *
     * @return BelongsToMany<Event, $this>
     */
    public function invitedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_invitations')
            ->withPivot('status', 'position', 'invited_at', 'responded_at');
    }

    /**
     * Whether an admin has locked this account. Locks last until an admin
     * unlocks them.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * How this user is named in event chat: first name and last initial,
     * like "Grace L.".
     */
    public function chatName(): string
    {
        return "{$this->first_name} ".substr($this->last_name, 0, 1).'.';
    }
}
