<?php

namespace App\Http\Resources;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Requires the shift relation.
 *
 * @mixin CashMovement
 */
class CashMovementListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'reason' => $this->reason,
            'amount_formatted' => $this->amount_formatted,
            'occurred_date_formatted' => $this->occurred_date_formatted,
            'occurred_time_formatted' => $this->occurred_time_formatted,
            'cashier_name' => $this->shift?->cashier_name,
            'pos_machine_code' => $this->shift?->pos_machine_code,
            'location_name' => $this->shift?->location_name,
            'location_code' => $this->shift?->location_code,
            'shift_url' => $this->shift?->cash_report_url,
        ];
    }
}
