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
            'barcode' => $this->barcode,
            'unit' => $this->unit,
            'selling_price' => (float) $this->selling_price,
            'price_formatted' => $this->price_formatted,
            'stock_quantity' => $this->stock_quantity,
            'stock_label' => $this->stock_label,
            'is_low_stock' => $this->is_low_stock,
            'category_id' => $this->product_category_id,
            'category_name' => $this->whenLoaded('category', fn (): ?string => $this->category?->name),
        ];
    }
}
