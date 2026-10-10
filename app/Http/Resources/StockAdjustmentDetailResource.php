<?php

namespace App\Http\Resources;

use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Load location, creator, items.product, items.unit and inventoryTransactions.
 *
 * @mixin StockAdjustment
 */
class StockAdjustmentDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'reason_label' => $this->reason_label,
            'notes' => $this->notes,
            'location' => $this->location?->name,
            'adjusted_at' => $this->adjusted_date_formatted,
            'created_by' => $this->creator?->name,
            'created_at' => $this->created_at_label,
            'completed_at' => $this->completed_at_label,
            'items' => StockAdjustmentItemResource::collection($this->items)->resolve($request),
            'movements' => RelatedInventoryTransactionResource::collection($this->inventoryTransactions)->resolve($request),
        ];
    }
}
