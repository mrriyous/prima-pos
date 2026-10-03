<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product as picked in stock screens. Load `inventoryBalance` and the active `units`.
 *
 * @mixin Product
 */
class InventoryProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'unit' => $this->unit,
            'stock' => $this->stock_on_hand,
            'cost_price' => (float) $this->cost_price,
            'average_cost' => $this->average_cost_on_hand,
            'minimum_stock' => (float) $this->minimum_stock,
            'is_low_stock' => $this->is_low_stock,
            'image_url' => $this->image_thumb_url,
            'units' => ProductUnitOptionResource::collection($this->units)->resolve($request),
        ];
    }
}
