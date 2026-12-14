<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppConfig extends Model
{
    use HasFactory;

    public const KEY_MEMBERSHIP_CONFIG = 'membership_config';
    public const KEY_MEMBERSHIP_DISABLED_PAYMENTS = 'membership_disabled_payments';

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    protected $casts = [
        'value' => 'array',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function defaultMembershipConfig(): array
    {
        return [
            'tom' => [
                'name' => 'Tier Tom',
                'discountPercent' => 1,
                'price' => 50000,
            ],
            'tomtom' => [
                'name' => 'Tier TomTom',
                'discountPercent' => 2,
                'price' => 100000,
            ],
            'tomtomtom' => [
                'name' => 'Tier TomTomTom',
                'discountPercent' => 3,
                'price' => 300000,
            ],
        ];
    }
}
