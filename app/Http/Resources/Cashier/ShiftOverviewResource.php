<?php

namespace App\Http\Resources\Cashier;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The cashier app's shift screen. Load with CashierShift::withOverview().
 *
 * @mixin CashierShift
 */
class ShiftOverviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $cashSales = (float) $this->cash_sales_total;
        $totalSales = max(0, $this->net_sales);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'cashier_name' => (string) $this->cashier?->name,
            'pos_machine_name' => (string) $this->posMachine?->name,
            'opened_at' => $this->opened_at->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'opening_cash' => (float) $this->opening_balance,
            'transaction_count' => (int) $this->sale_count,
            'total_sales' => $totalSales,
            'cash_sales' => $cashSales,
            'non_cash_sales' => max(0, $totalSales - $cashSales),
            'cash_in' => (float) $this->cash_in_total,
            'cash_out' => (float) $this->cash_out_total,
            'cash_refunds' => (float) $this->cash_returns_total,
            'expected_cash' => $this->expected_balance,
            'actual_closing_cash' => $this->closing_counted_balance === null ? null : (float) $this->closing_counted_balance,
            'closing_difference' => $this->difference === null ? null : (float) $this->difference,
            'closing_note' => $this->closing_notes,
            'recent_transactions' => $this->sales->map(fn (Sale $sale): array => [
                'receipt_number' => $sale->invoice_number,
                'occurred_at' => $sale->completed_at->toIso8601String(),
                'item_count' => $sale->items->count(),
                'total' => (float) $sale->total,
                'payment_method' => $sale->payment_label,
            ])->values(),
            'movements' => $this->movements->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type,
                'amount' => (float) $movement->amount,
                'reason' => $movement->reason,
                'occurred_at' => $movement->occurred_at->toIso8601String(),
                'user_name' => (string) $movement->user?->name,
            ])->values(),
        ];
    }
}
