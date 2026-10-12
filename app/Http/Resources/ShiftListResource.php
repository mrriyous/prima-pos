<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Requires withCashTotals().
 *
 * @mixin CashierShift
 */
class ShiftListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'cashier_name' => $this->cashier_name,
            'pos_machine_name' => $this->pos_machine_name,
            'pos_machine_code' => $this->pos_machine_code,
            'location_name' => $this->location_name,
            'location_code' => $this->location_code,
            'opened_date_formatted' => $this->opened_date_formatted,
            'opened_time_formatted' => $this->opened_time_formatted,
            'closed_date_formatted' => $this->closed_date_formatted,
            'closed_time_formatted' => $this->closed_time_formatted,
            'sale_count' => (int) $this->sale_count,
            'expected_balance_formatted' => CashierShift::formatRupiah($this->expected_cash),
            'difference_formatted' => $this->difference_formatted,
            'difference_status' => $this->difference_status,
            'report_url' => $this->report_url,
        ];
    }
}
