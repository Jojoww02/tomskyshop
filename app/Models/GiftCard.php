<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GiftCard extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_REDEEMED = 'REDEEMED';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_VOID = 'VOID';

    protected $fillable = [
        'code',
        'amount',
        'status',
        'redeemed_by_buyer_id',
        'redeemed_at',
        'redeemed_ip',
        'expires_at',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'amount' => 'integer',
        'redeemed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function redeemedByBuyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class, 'redeemed_by_buyer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateCode(string $prefix = 'TOMSKY'): string
    {
        $part1 = Str::upper(Str::random(4));
        $part2 = Str::upper(Str::random(4));
        $part3 = Str::upper(Str::random(4));

        return "{$prefix}-{$part1}-{$part2}-{$part3}";
    }
}
