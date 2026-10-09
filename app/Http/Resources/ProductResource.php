<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'barcode' => $this->main_barcode,
            'barcode_display' => $this->main_barcode ?: '—',
            'category_code' => $this->category?->code,
            'category_display' => $this->category_label,
            'sale_price_label' => $this->sale_price_label,
            'wholesale_price_label' => $this->wholesale_price_label,
            'is_active' => $this->is_active,
            'status_label' => $this->status_label,
            'image_url' => $this->image_thumb_url,
        ];
    }
}
