<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VerifiedGameAccount extends Model
{
    use HasFactory;

    public const STATUS_VERIFIED = 'verified';
    public const STATUS_PENDING = 'pending';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'game_slug',
        'customer_no',
        'target_user_id',
        'target_zone_id',
        'nickname',
        'status',
        'ref_id',
        'sn',
        'last_message',
        'verified_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
    ];
}
