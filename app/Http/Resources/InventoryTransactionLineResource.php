<?php

namespace App\Http\Resources;

use App\Models\InventoryTransactionLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryTransactionLine */
class InventoryTransactionLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'product' => $this->product->name,
            'sku' => $this->product->sku,
            'base_quantity' => (float) $this->base_quantity,
            'quantity_label' => $this->quantity_label,
            'balance_quantity_after_label' => $this->balance_quantity_after_label,
            'total_cost' => (float) $this->total_cost,
            'total_cost_label' => $this->total_cost_label,
        ];
    }
}
