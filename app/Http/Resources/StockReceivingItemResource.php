<?php

namespace App\Http\Resources;

use App\Models\StockReceivingItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A read-only receiving line as the detail pages show it.
 *
 * @mixin StockReceivingItem
 */
class StockReceivingItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_name' => $this->product->name,
            'sku' => $this->product->sku,
            'notes' => $this->notes,
            'quantity_label' => $this->quantity_label,
            'base_quantity_label' => $this->base_quantity_label,
            'old_stock_label' => $this->old_stock_label,
            'new_stock_label' => $this->new_stock_label,
            'unit_cost_label' => $this->unit_cost_label,
            'subtotal_label' => $this->subtotal_label,
            'allocated_delivery_cost_label' => $this->allocated_delivery_cost_label,
            'landed_subtotal_label' => $this->landed_subtotal_label,
        ];
    }
}
