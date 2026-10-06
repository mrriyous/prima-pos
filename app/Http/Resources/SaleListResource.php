<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class SaleListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'completed_at' => $this->completed_at,
            'local_date' => $this->local_date,
            'local_date_formatted' => $this->local_date_formatted,
            'local_time' => $this->local_time,
            'local_time_formatted' => $this->local_time_formatted,
            'cashier' => $this->cashier->name,
            'pos_machine_code' => $this->shift->pos_machine_code,
            'location' => $this->location?->name,
            'location_code' => $this->location_code,
            'items_count' => $this->items_count,
            'payment_method' => $this->paymentMethodCode(),
            'payment_label' => $this->payment_label,
            'total' => (float) $this->total,
            'total_formatted' => CashierShift::formatRupiah($this->total),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'status_badge_class' => $this->status_badge_class,
            'refunded_amount_formatted' => CashierShift::formatRupiah($this->refunded_amount),
        ];
    }
}
