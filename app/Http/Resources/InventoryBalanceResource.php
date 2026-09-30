<?php

namespace App\Http\Resources;

use App\Models\InventoryBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryBalance */
class InventoryBalanceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $product = $this->product->setRelation('inventoryBalance', $this->resource);

        return [
            'id' => $this->id,
            'product_id' => $product->id,
            'product' => $product->name,
            'sku' => $product->sku,
            'location' => $this->location->name,
            'quantity' => (float) $this->quantity,
            'unit' => $product->unit,
            'average_cost' => (float) $this->average_cost,
            'stock_value' => (float) $this->stock_value,
            'minimum_stock' => (float) $product->minimum_stock,
            'is_low_stock' => $product->is_low_stock,
            'product_option' => InventoryProductResource::make($product)->resolve($request),
        ];
    }
}
