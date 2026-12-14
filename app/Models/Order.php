<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'user_id',
        'buyer_id',
        'game_id',
        'product_id',
        'target_user_id',
        'target_nickname',
        'buyer_phone',
        'quantity',
        'membership_tier',
        'total_amount',
        'discount_amount',
        'membership_discount_amount',
        'final_amount',
        'sell_price_rupiah',
        'status',
        'payment_status',
        'flow_status',
        'payment_method',
        'payment_proof_url',
        'digiflazz_ref_id',
        'digiflazz_status',
        'digiflazz_rc',
        'digiflazz_sn',
        'digiflazz_message',
        'paid_at',
        'refunded_at',
        'admin_notes',
        'wa_notifications_sent',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'membership_discount_amount' => 'integer',
        'final_amount' => 'decimal:2',
        'sell_price_rupiah' => 'integer',
        'quantity' => 'integer',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
        'wa_notifications_sent' => 'array',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';
    const STATUS_CANCELLED = 'cancelled';

    const PAYMENT_STATUS_UNPAID = 'unpaid';
    const PAYMENT_STATUS_PAID = 'paid';
    const PAYMENT_STATUS_FAILED = 'failed';

    const FLOW_WAITING_PAYMENT = 'WAITING_PAYMENT';
    const FLOW_PAID = 'PAID';
    const FLOW_PROCESSING_SUPPLIER = 'PROCESSING_SUPPLIER';
    const FLOW_SUCCESS = 'SUCCESS';
    const FLOW_FAILED_SUPPLIER = 'FAILED_SUPPLIER';
    const FLOW_FAILED = 'FAILED';
    const FLOW_REFUNDED = 'REFUNDED';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function promoUsage(): HasOne
    {
        return $this->hasOne(PromoUsage::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_STATUS_PAID;
    }

    public static function generateOrderNumber(): string
    {
        $date = now()->format('Ymd');
        $random = str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);
        return "ORD-{$date}-{$random}";
    }
}
