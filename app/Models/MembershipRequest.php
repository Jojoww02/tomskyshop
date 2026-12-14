<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipRequest extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';

    public const STATUS_PENDING = 'Pending';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_REJECTED = 'Rejected';

    public const PAYMENT_SALDO_BUYER = 'SALDO_BUYER';

    protected $fillable = [
        'id',
        'buyer_id',
        'buyer_username',
        'buyer_name',
        'current_tier',
        'target_tier',
        'amount',
        'unique_code',
        'final_amount',
        'payment_method',
        'proof_url',
        'status',
        'note',
        'processed_by',
        'processed_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'unique_code' => 'integer',
        'final_amount' => 'integer',
        'processed_at' => 'datetime',
    ];

    public static function generateId(): string
    {
        return 'MBR-' . now()->format('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
