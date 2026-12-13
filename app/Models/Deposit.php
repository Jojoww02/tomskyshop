<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Deposit extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_CANCELLED = 'CANCELLED';

    protected $fillable = [
        'deposit_code',
        'buyer_id',
        'amount',
        'unique_code',
        'final_amount',
        'payment_method',
        'sender_name',
        'proof_url',
        'status',
        'approved_by',
        'approved_at',
        'rejected_at',
        'digiflazz_saldo_snapshot',
        'admin_notes',
    ];

    protected $casts = [
        'amount' => 'integer',
        'unique_code' => 'integer',
        'final_amount' => 'integer',
        'digiflazz_saldo_snapshot' => 'integer',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function generateDepositCode(): string
    {
        return 'DEP-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
    }
}
