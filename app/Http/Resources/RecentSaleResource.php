<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class RecentSaleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'cashier' => $this->cashier->name,
            'payment_method' => $this->payment_label,
            'total' => CashierShift::formatRupiah($this->net_total),
            'completed_at' => $this->presentedLocalTime('H:i'),
            'completed_at_full' => $this->presentedLocalTime(),
            'status_label' => $this->status_label,
        ];
    }
}
