<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EmailInviteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $inviter_id
 * @property string $email
 * @property string $token
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property int|null $accepted_user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['inviter_id', 'email', 'accepted_at', 'accepted_user_id'])]
#[Hidden(['token'])]
class EmailInvite extends Model
{
    /** @use HasFactory<EmailInviteFactory> */
    use HasFactory;

    /**
     * How many days a referral link stays valid after being sent.
     */
    public const EXPIRY_DAYS = 7;

    /**
     * Fill in the signup token and sent/expiry timestamps for new invites.
     */
    protected static function booted(): void
    {
        static::creating(function (EmailInvite $invite): void {
            $invite->token ??= static::generateToken();
            $invite->sent_at ??= now();
            $invite->expires_at ??= now()->addDays(self::EXPIRY_DAYS);
        });
    }

    /**
     * Generate a random token for a referral signup link.
     */
    public static function generateToken(): string
    {
        return Str::random(32);
    }

    /**
     * The user who sent this invite.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    /**
     * The account created by accepting this invite, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function acceptedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_user_id');
    }

    /**
     * Whether someone has already signed up through this invite.
     */
    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /**
     * Whether the referral link is past its expiry.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
