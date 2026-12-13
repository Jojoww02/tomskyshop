<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigiflazzDeposit extends Model
{
    use HasFactory;

    public const STATUS_REQUESTED = 'REQUESTED';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_COMPLETED = 'COMPLETED';

    protected $fillable = [
        'requested_by',
        'bank',
        'owner_name',
        'requested_amount',
        'transfer_amount',
        'notes',
        'rc',
        'status',
        'raw_response',
    ];

    protected $casts = [
        'requested_amount' => 'integer',
        'transfer_amount' => 'integer',
        'raw_response' => 'array',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
