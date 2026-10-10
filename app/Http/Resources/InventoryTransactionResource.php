<?php

namespace App\Http\Resources;

use App\Models\InventoryTransaction;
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
            'occurred_date_formatted' => $this->occurred_date_formatted,
            'occurred_time_formatted' => $this->occurred_time_formatted,
            'notes' => $this->notes,
            'user' => $this->user?->name,
            'reference_number' => $this->reference_number,
            'reference_url' => $this->reference_url,
            'lines' => InventoryTransactionLineResource::collection($this->lines)->resolve($request),
        ];
    }
}
