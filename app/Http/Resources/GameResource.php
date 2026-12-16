<?php

namespace App\Http\Resources;

use App\Services\DigiflazzService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $categorySlug = $this->relationLoaded('category') ? $this->category?->slug : null;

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
            'has_check_sku' => trim((string) ($this->check_sku_code ?? '')) !== '',
            'category' => new CategoryResource($this->whenLoaded('category')),
            'category_id' => $this->category_id,
            'category_name' => $this->when(!$this->relationLoaded('category'), $this->category?->name),
            'products_count' => $this->when($this->relationLoaded('products'), fn() => $this->products->count()),
            'products' => ProductResource::collection($this->whenLoaded('products')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
