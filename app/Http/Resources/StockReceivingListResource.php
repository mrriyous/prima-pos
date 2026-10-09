<?php

namespace App\Http\Resources;

use App\Models\StockReceiving;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockReceiving */
class StockReceivingListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'received_at' => $this->received_at_label,
            'received_at_raw' => $this->received_at_date,
            'recorded_at' => $this->recorded_at_label,
            'branch' => $this->location->name,
            'reason' => $this->reason,
            'reason_label' => $this->reason_label,
            'supplier_name' => $this->supplier_name,
            'items_count' => $this->items_count,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_by' => $this->creator->name,
        ];
    }
}
