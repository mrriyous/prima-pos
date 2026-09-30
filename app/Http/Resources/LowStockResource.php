<?php

namespace App\Http\Resources;

use App\Models\InventoryBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryBalance */
class LowStockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->product->name,
            'sku' => $this->product->sku,
            'quantity' => (float) $this->quantity,
            'unit' => $this->product->unit,
            'minimum_stock' => (float) $this->product->minimum_stock,
        ];
    }
}
