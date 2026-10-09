<?php

namespace App\Http\Resources;

use App\Models\InventoryTransaction;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Load location, creator, completedBy, items.product.units and items.unit; movements need inventoryTransactions.
 *
 * @mixin StockReceiving
 */
class StockReceivingDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'received_at' => $this->received_at_date,
            'received_at_display' => $this->received_at_label,
            'branch' => $this->location->name,
            'reason' => $this->reason,
            'reason_label' => $this->reason_label,
            'supplier_name' => $this->supplier_name,
            'notes' => $this->notes,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_by' => $this->creator->name,
            'completed_by' => $this->completedBy?->name,
            'completed_at' => $this->completed_at_label,
            'items' => $this->items->map(fn (StockReceivingItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product->name,
                'sku' => $item->product->sku,
                'base_unit' => $item->product->unit,
                'unit_id' => $item->unit_id,
                'unit_name' => $item->unit->name,
                'unit_abbreviation' => $item->unit->abbreviation,
                'conversion_quantity' => (float) $item->unit->conversion_quantity,
                'quantity' => (float) $item->quantity,
                'base_quantity' => (float) $item->base_quantity,
                'old_stock' => $item->old_stock !== null ? (float) $item->old_stock : null,
                'new_stock' => $item->new_stock !== null ? (float) $item->new_stock : null,
                'unit_cost' => $item->unit_cost !== null ? (float) $item->unit_cost : null,
                'notes' => $item->notes,
                'units' => ProductUnitOptionResource::collection($item->unit_options)->resolve($request),
            ])->values(),
            'movements' => $this->whenLoaded('inventoryTransactions', fn () => $this->inventoryTransactions
                ->map(fn (InventoryTransaction $transaction): array => [
                    'id' => $transaction->id,
                    'number' => $transaction->transaction_number,
                    'type' => $transaction->type,
                    'type_label' => $transaction->type_label,
                    'occurred_at' => $transaction->occurred_at_label,
                ])->values(), []),
        ];
    }
}
