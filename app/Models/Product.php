<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    public const PASS_PACKAGE_TYPES = [
        'pass',
        'diamond_pass',
        'weekly_pass',
        'monthly_pass',
        'bundle',
        'membership',
        'member',
        'subscription',
        'welkin',
        'starlight',
        'card',
        'royale_pass',
        'battle_pass',
        'booyah_pass',
        'wild_pass',
    ];

    protected $fillable = [
        'game_id',
        'name',
        'slug',
        'buyer_sku_code',
        'description',
        'price',
        'original_price',
        'digiflazz_base_price',
        'flash_sale_price',
        'image_url',
        'package_type',
        'game_currency_amount',
        'bonus_amount',
        'is_featured',
        'is_flash_sale',
        'flash_sale_ends_at',
        'is_active',
        'stock',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'digiflazz_base_price' => 'decimal:2',
        'flash_sale_price' => 'decimal:2',
        'is_featured' => 'boolean',
        'is_flash_sale' => 'boolean',
        'flash_sale_ends_at' => 'datetime',
        'is_active' => 'boolean',
        'stock' => 'integer',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function getDiscountPercentage(): ?int
    {
        if ($this->original_price && $this->original_price > $this->price) {
            return round((($this->original_price - $this->price) / $this->original_price) * 100);
        }
        return null;
    }

    public function isFlashSaleActive(): bool
    {
        if (!$this->is_flash_sale || !$this->flash_sale_price) {
            return false;
        }

        if (!$this->flash_sale_ends_at) {
            return true;
        }

        return $this->flash_sale_ends_at->isFuture();
    }

    public function getEffectivePrice(): float
    {
        if ($this->isFlashSaleActive()) {
            return (float) $this->flash_sale_price;
        }

        return (float) $this->price;
    }

    public static function isPassName(?string $name): bool
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(pass|bundle|membership|member|starlight|twilight|welkin|gnostic|booyah|weekly\s*card|monthly\s*card|weekly\s*elite|monthly\s*epic|weekly\s*deal|subscription|langganan|mingguan|bulanan)\b/i',
            $clean
        );
    }

    public const VOUCHER_PACKAGE_TYPES = [
        'voucher',
        'aktivasi_voucher',
        'paket_tv',
    ];

    public function isPassPackage(): bool
    {
        $type = strtolower(trim((string) ($this->package_type ?? '')));
        if ($type !== '' && in_array($type, self::VOUCHER_PACKAGE_TYPES, true)) {
            return false;
        }

        if (
            $type !== ''
            && (
                in_array($type, self::PASS_PACKAGE_TYPES, true)
                || str_contains($type, 'pass')
                || str_contains($type, 'bundle')
                || str_contains($type, 'member')
            )
        ) {
            return true;
        }

        return self::isPassName($this->name);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
