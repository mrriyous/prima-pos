<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductFormResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'cost_price' => (float) $this->cost_price,
            'product_category_id' => $this->product_category_id,
            'minimum_stock' => (float) $this->minimum_stock,
            'is_active' => $this->is_active,
            'base_unit' => $this->unit,
            'image_url' => $this->image_url,
            'image_medium_url' => $this->image_medium_url,
            'image_thumb_url' => $this->image_thumb_url,
            'image_original_url' => $this->image_original_url,
        ];
    }
}
