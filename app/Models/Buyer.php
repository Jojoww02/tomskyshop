<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Buyer extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_SUSPENDED = 'SUSPENDED';

    public const TIER_REGULAR = 'regular';
    public const TIER_TOM = 'tom';
    public const TIER_TOMTOM = 'tomtom';
    public const TIER_TOMTOMTOM = 'tomtomtom';

    public const VALID_TIERS = [
        self::TIER_REGULAR,
        self::TIER_TOM,
        self::TIER_TOMTOM,
        self::TIER_TOMTOMTOM,
    ];

    public const UPGRADEABLE_TIERS = [
        self::TIER_TOM,
        self::TIER_TOMTOM,
        self::TIER_TOMTOMTOM,
    ];

    protected $fillable = [
        'user_id',
        'google_id',
        'name',
        'email',
        'phone',
        'avatar_url',
        'balance',
        'status',
        'membership_tier',
        'membership_updated_at',
        'failed_gift_card_attempts',
        'gift_card_locked_until',
    ];

    protected $casts = [
        'balance' => 'integer',
        'failed_gift_card_attempts' => 'integer',
        'gift_card_locked_until' => 'datetime',
        'membership_updated_at' => 'datetime',
    ];

    protected $attributes = [
        'balance' => 0,
        'status' => self::STATUS_ACTIVE,
        'membership_tier' => self::TIER_REGULAR,
        'failed_gift_card_attempts' => 0,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function giftCards(): HasMany
    {
        return $this->hasMany(GiftCard::class, 'redeemed_by_buyer_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function membershipRequests(): HasMany
    {
        return $this->hasMany(MembershipRequest::class);
    }

    public static function tierRank(?string $tier): int
    {
        return match (strtolower(trim((string) $tier))) {
            self::TIER_TOM => 1,
            self::TIER_TOMTOM => 2,
            self::TIER_TOMTOMTOM => 3,
            default => 0,
        };
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isGiftCardLocked(): bool
    {
        return $this->gift_card_locked_until !== null && $this->gift_card_locked_until->isFuture();
    }

    public static function resolveForUser(User $user): self
    {
        $existing = static::query()
            ->where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->first();

        if ($existing) {
            $updates = [];
            if ($existing->user_id === null) {
                $updates['user_id'] = $user->id;
            }
            if ($existing->google_id === null && !empty($user->google_id)) {
                $updates['google_id'] = $user->google_id;
            }
            if ($existing->phone === null && !empty($user->phone)) {
                $updates['phone'] = $user->phone;
            }
            if ($existing->avatar_url === null && !empty($user->avatar_url)) {
                $updates['avatar_url'] = $user->avatar_url;
            }
            if (!empty($updates)) {
                $existing->update($updates);
            }

            return $existing;
        }

        return static::create([
            'user_id' => $user->id,
            'google_id' => $user->google_id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'balance' => (int) round((float) ($user->balance ?? 0)),
            'status' => $user->is_active ? self::STATUS_ACTIVE : self::STATUS_SUSPENDED,
        ]);
    }
}
