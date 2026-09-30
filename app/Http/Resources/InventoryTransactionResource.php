<?php

namespace App\Http\Resources;

use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryTransaction */
class InventoryTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->transaction_number,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'occurred_at' => $this->occurred_at_label,
            'notes' => $this->notes,
            'user' => $this->user?->name,
            'balance_after' => $this->balance_after,
            'lines' => $this->lines->map(fn (InventoryTransactionLine $line): array => [
                'product' => $line->product->name,
                'sku' => $line->product->sku,
                'unit' => $line->unit_name,
                'quantity' => (float) $line->quantity,
                'base_quantity' => (float) $line->base_quantity,
                'unit_cost' => (float) $line->unit_cost,
                'total_cost' => (float) $line->total_cost,
                'average_cost_after' => (float) $line->average_cost_after,
                'balance_quantity_after' => (float) $line->balance_quantity_after,
            ]),
        ];
    }
}
