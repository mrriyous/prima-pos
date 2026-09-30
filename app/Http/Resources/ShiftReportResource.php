<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Requires withCashTotals() and the cashier and posMachine relations.
 *
 * @mixin CashierShift
 */
class ShiftReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'cashier_name' => $this->cashier?->name,
            'pos_machine_name' => $this->posMachine?->name,
            'opened_at_formatted' => $this->opened_at_formatted,
            'opened_at_short' => $this->getLocalTime('opened_at', format: 'H:i'),
            'closed_at_formatted' => $this->closed_at_formatted,
            'sale_count' => (int) $this->sale_count,
            'opening_balance_formatted' => CashierShift::formatRupiah($this->opening_balance),
            'cash_in_total_formatted' => CashierShift::formatRupiah($this->cash_in_total),
            'cash_out_total_formatted' => CashierShift::formatRupiah($this->cash_out_total),
            'net_sales_formatted' => CashierShift::formatRupiah($this->net_sales),
            'expected_balance_formatted' => CashierShift::formatRupiah($this->expected_cash),
            'closing_counted_balance_formatted' => $this->closing_counted_balance === null
                ? null
                : CashierShift::formatRupiah($this->closing_counted_balance),
            'difference_formatted' => $this->difference === null
                ? null
                : CashierShift::formatRupiah($this->difference),
            'payment_totals' => $this->payment_totals,
        ];
    }
}
