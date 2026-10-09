<?php

namespace App\Http\Resources;

use App\Models\ProductPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A price period under a unit on the product edit page. Load with location and creator.
 *
 * @mixin ProductPrice
 */
class ProductPriceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'location_id' => $this->location_id,
            'scope_label' => $this->scope_label,
            'amount' => (float) $this->amount,
            'amount_label' => $this->amount_label,
            'amount_wholesale' => (float) $this->amount_wholesale,
            'amount_wholesale_label' => $this->amount_wholesale_label,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'starts_at_label' => $this->starts_at_label,
            'starts_date' => $this->starts_date,
            'starts_time' => $this->starts_time,
            'ends_at' => $this->ends_at?->toIso8601String(),
            'ends_at_label' => $this->ends_at_label,
            'ends_date' => $this->ends_date,
            'ends_time' => $this->ends_time,
            'active_period' => $this->active_period,
            'updated_date' => $this->updated_date,
            'updated_time' => $this->updated_time,
            'reason' => $this->change_reason,
            'creator_name' => $this->creator?->name,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'delete_description' => $this->delete_description,
        ];
    }
}
