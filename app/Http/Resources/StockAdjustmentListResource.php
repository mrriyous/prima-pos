<?php

namespace App\Http\Resources;

use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockAdjustment */
class StockAdjustmentListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'location_name' => $this->location?->name,
            'location_code' => $this->location?->code,
            'reason_label' => $this->reason_label,
            'items_count' => $this->items_count,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_by' => $this->creator?->name,
            'adjusted_date_formatted' => $this->adjusted_date_formatted,
            'created_date_formatted' => $this->created_date_formatted,
            'created_time_formatted' => $this->created_time_formatted,
        ];
    }
}
