<?php

namespace App\Http\Resources;

use App\Services\DigiflazzService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $categorySlug = $this->relationLoaded('category') ? $this->category?->slug : null;
        $hasCheckSku = trim((string) ($this->check_sku_code ?? '')) !== '';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'banner_url' => $this->banner_url,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'catalog_group' => DigiflazzService::isVoucherCategorySlug($categorySlug) ? 'voucher' : 'game',
            'target_input_mode' => DigiflazzService::resolveTargetInputMode((string) $this->slug, $categorySlug),
            'has_check_sku' => $hasCheckSku,
            'requires_account_check' => $this->slug === 'mobile-legends' || $hasCheckSku,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'category_id' => $this->category_id,
            'products' => ProductResource::collection($this->whenLoaded('products')),
            'regular_products' => ProductResource::collection(
                $this->whenLoaded('products', fn() => $this->products->filter(fn($p) => !$p->isPassPackage())->values())
            ),
            'pass_products' => ProductResource::collection(
                $this->whenLoaded('products', fn() => $this->products->filter(fn($p) => $p->isPassPackage())->values())
            ),
            'featured_products' => ProductResource::collection(
                $this->whenLoaded('products', fn() => $this->products->filter(fn($p) => $p->is_featured)->values())
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
