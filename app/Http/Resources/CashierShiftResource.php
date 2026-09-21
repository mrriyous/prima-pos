<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashierShift */
class CashierShiftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $cashIn = (float) ($this->cash_in_total ?? 0);
        $cashOut = (float) ($this->cash_out_total ?? 0);
        $cashSales = (float) ($this->cash_sales_total ?? 0);
        $cashReturns = (float) ($this->cash_returns_total ?? 0);
        $netSales = (float) ($this->sales_total ?? 0) - (float) ($this->refunded_total ?? 0);
        $nonCashSales = max(0, $netSales - $cashSales);
        $expected = $this->status === 'open'
            ? $this->expected_balance
            : (float) $this->expected_closing_balance;
        $user = $request->user();
        $isOwner = $user instanceof User && (int) $user->id === (int) $this->user_id;
        $canSeeExpected = $this->status !== CashierShift::STATUS_OPEN
            || $isOwner
            || ($user instanceof User && Access::allows($user, Access::SUPERVISE_SHIFTS));

        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'pos_machine_name' => $this->whenLoaded('posMachine', fn (): ?string => $this->posMachine?->name),
            'cashier_name' => $this->whenLoaded('cashier', fn (): ?string => $this->cashier?->name),
            'opening_balance' => (float) $this->opening_balance,
            'opening_balance_formatted' => $this->resource::formatRupiah($this->opening_balance),
            'cash_in_total' => $cashIn,
            'cash_in_total_formatted' => $this->resource::formatRupiah($cashIn),
            'cash_out_total' => $cashOut,
            'cash_out_total_formatted' => $this->resource::formatRupiah($cashOut),
            'cash_returns_total' => $cashReturns,
            'cash_returns_total_formatted' => $this->resource::formatRupiah($cashReturns),
            'sale_count' => (int) ($this->sale_count ?? 0),
            'net_sales_formatted' => $this->resource::formatRupiah($netSales),
            'cash_sales_formatted' => $this->resource::formatRupiah($cashSales),
            'non_cash_sales_formatted' => $this->resource::formatRupiah($nonCashSales),
            'expected_balance' => $canSeeExpected ? $expected : null,
            'expected_balance_formatted' => $canSeeExpected ? $this->resource::formatRupiah($expected) : null,
            'closing_counted_balance_formatted' => $this->closing_counted_balance === null ? null : $this->resource::formatRupiah($this->closing_counted_balance),
            'difference_formatted' => $this->difference === null ? null : $this->resource::formatRupiah($this->difference),
            'closing_notes' => $this->closing_notes,
            'opened_at_formatted' => $this->opened_at_formatted,
            'opened_at_iso' => $this->opened_at->toIso8601String(),
            'closed_at_formatted' => $this->closed_at_formatted,
            'movements' => CashMovementResource::collection($this->whenLoaded('movements')),
        ];
    }
}
