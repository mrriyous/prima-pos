<?php

namespace App\Http\Resources;

use App\Models\StockAdjustmentItem;
use App\Support\NumberFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockAdjustmentItem */
class StockAdjustmentItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_name' => $this->product->name,
            'sku' => $this->product->sku,
            'base_quantity' => $this->base_quantity,
            'quantity_label' => $this->quantity_label,
            'target_quantity_label' => $this->target_quantity === null || $this->new_stock !== null
                ? null
                : NumberFormat::quantity($this->target_quantity).' '.$this->unit->name,
            'base_quantity_label' => $this->base_quantity_label,
            'old_stock_label' => $this->old_stock_label,
            'new_stock_label' => $this->new_stock_label,
        ];
    }
}
