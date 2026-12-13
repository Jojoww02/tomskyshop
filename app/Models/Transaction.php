<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Transaction extends Model
{
    use HasFactory;

    public const TYPE_DEPOSIT = 'DEPOSIT';
    public const TYPE_GIFT_CARD = 'GIFT_CARD';
    public const TYPE_ORDER_PAYMENT = 'ORDER_PAYMENT';
    public const TYPE_ORDER_REFUND = 'ORDER_REFUND';
    public const TYPE_ADMIN_CREDIT = 'ADMIN_CREDIT';
    public const TYPE_ADMIN_DEBIT = 'ADMIN_DEBIT';

    // Backward-compatible aliases
    public const TYPE_TOPUP = 'DEPOSIT';
    public const TYPE_WITHDRAWAL = 'ADMIN_DEBIT';
    public const TYPE_PURCHASE = 'ORDER_PAYMENT';
    public const TYPE_REFUND = 'ORDER_REFUND';
    public const TYPE_BONUS = 'GIFT_CARD';

    public const DIRECTION_CREDIT = 'CREDIT';
    public const DIRECTION_DEBIT = 'DEBIT';

    public const FLOW_PENDING = 'PENDING';
    public const FLOW_PAID = 'PAID';
    public const FLOW_PROCESSING = 'PROCESSING';
    public const FLOW_COMPLETED = 'COMPLETED';
    public const FLOW_FAILED = 'FAILED';
    public const FLOW_REFUNDED = 'REFUNDED';

    protected $fillable = [
        'trx_code',
        'buyer_id',
        'user_id',
        'type',
        'direction',
        'amount',
        'balance_before',
        'balance_after',
        'flow_status',
        'idempotency_key',
        'reference_type',
        'reference_id',
        'description',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Transaction $tx) {
            if (empty($tx->trx_code)) {
                $tx->trx_code = self::generateTrxCode();
            }
        });
    }

    public static function generateTrxCode(): string
    {
        return 'TRX-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6));
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
