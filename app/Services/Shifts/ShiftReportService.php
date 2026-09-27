<?php

namespace App\Services\Shifts;

use App\Facades\Timezone;
use App\Models\CashierShift;
use App\Models\Sale;
use Illuminate\Support\Collection;

class ShiftReportService
{
    /** @return Collection<int, CashierShift> */
    public function openShifts(): Collection
    {
        return CashierShift::query()
            ->with(['cashier', 'posMachine'])
            ->withCashTotals()
            ->where('status', CashierShift::STATUS_OPEN)
            ->orderBy('opened_at')
            ->get();
    }

    /**
     * @return array{
     *     openShifts: list<array<string, mixed>>,
     *     shiftSales: list<array<string, mixed>>
     * }
     */
    public function dashboardSnapshot(): array
    {
        $openShifts = $this->openShifts();
        $sales = Sale::query()
            ->with(['cashier', 'payments'])
            ->whereIn('cashier_shift_id', $openShifts->pluck('id'))
            ->where('status', '!=', Sale::STATUS_VOIDED)
            ->latest('completed_at')
            ->limit(8)
            ->get();

        return [
            'openShifts' => $openShifts->map(fn (CashierShift $shift): array => $this->present($shift))->values()->all(),
            'shiftSales' => $sales->map(fn (Sale $sale): array => $this->presentSale($sale))->values()->all(),
        ];
    }

    /**
     * @return array{
     *     date: string,
     *     shifts: list<array<string, mixed>>,
     *     selected_shift_id: int|null,
     *     sales: list<array<string, mixed>>
     * }
     */
    public function forDate(string $localDate, ?int $shiftId): array
    {
        [$start, $end] = Timezone::localDayToUtcRange($localDate);
        $shifts = CashierShift::query()
            ->with(['cashier', 'posMachine'])
            ->withCashTotals()
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('opened_at', [$start, $end])
                    ->orWhereBetween('closed_at', [$start, $end])
                    ->orWhere(function ($open) use ($end): void {
                        $open->where('status', CashierShift::STATUS_OPEN)
                            ->where('opened_at', '<=', $end);
                    });
            })
            ->orderByDesc('opened_at')
            ->get();

        $selected = $shifts->firstWhere('id', $shiftId) ?? $shifts->first();
        $sales = [];
        if ($selected instanceof CashierShift) {
            $sales = $selected->sales()
                ->with(['cashier', 'payments'])
                ->where('status', '!=', Sale::STATUS_VOIDED)
                ->latest('completed_at')
                ->limit(50)
                ->get()
                ->map(fn (Sale $sale): array => $this->presentSale($sale))
                ->values()
                ->all();
        }

        return [
            'date' => $localDate,
            'shifts' => $shifts->map(fn (CashierShift $shift): array => $this->present($shift))->values()->all(),
            'selected_shift_id' => $selected?->id,
            'sales' => $sales,
        ];
    }

    /** @return array<string, mixed> */
    public function present(CashierShift $shift): array
    {
        $expected = $shift->status === CashierShift::STATUS_OPEN
            ? $shift->expected_balance
            : (float) $shift->expected_closing_balance;
        $netSales = (float) ($shift->sales_total ?? 0) - (float) ($shift->refunded_total ?? 0);
        $paymentTotals = $this->paymentTotalsForShift($shift);

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'status_label' => $shift->status_label,
            'cashier_name' => $shift->cashier?->name,
            'pos_machine_name' => $shift->posMachine?->name,
            'opened_at_formatted' => $shift->opened_at_formatted,
            'opened_at_short' => $shift->getLocalTime('opened_at', format: 'H:i'),
            'closed_at_formatted' => $shift->closed_at_formatted,
            'sale_count' => (int) ($shift->sale_count ?? 0),
            'opening_balance_formatted' => CashierShift::formatRupiah($shift->opening_balance),
            'cash_in_total_formatted' => CashierShift::formatRupiah($shift->cash_in_total),
            'cash_out_total_formatted' => CashierShift::formatRupiah($shift->cash_out_total),
            'net_sales_formatted' => CashierShift::formatRupiah($netSales),
            'expected_balance_formatted' => CashierShift::formatRupiah($expected),
            'closing_counted_balance_formatted' => $shift->closing_counted_balance === null
                ? null
                : CashierShift::formatRupiah($shift->closing_counted_balance),
            'difference_formatted' => $shift->difference === null
                ? null
                : CashierShift::formatRupiah($shift->difference),
            'payment_totals' => $paymentTotals,
        ];
    }

    /** @return array<string, mixed> */
    public function presentSale(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'cashier' => $sale->cashier->name,
            'payment_method' => $sale->payment_label,
            'total' => CashierShift::formatRupiah((float) $sale->total - (float) $sale->refunded_amount),
            'completed_at' => $sale->presentedLocalTime('H:i'),
            'completed_at_full' => $sale->presentedLocalTime(),
            'status_label' => $sale->status_label,
        ];
    }

    /**
     * @return list<array{code: string, name: string, sale_count: int, total: float, total_formatted: string, affects_cash_drawer: bool}>
     */
    private function paymentTotalsForShift(CashierShift $shift): array
    {
        $sales = Sale::query()
            ->with('payments')
            ->where('cashier_shift_id', $shift->id)
            ->where('status', '!=', Sale::STATUS_VOIDED)
            ->get(['id', 'total', 'refunded_amount']);

        $grouped = [];
        foreach ($sales as $sale) {
            $total = (float) $sale->total;
            foreach ($sale->payments as $payment) {
                $code = $payment->method_code;
                if (! isset($grouped[$code])) {
                    $grouped[$code] = [
                        'code' => $code,
                        'name' => $payment->method_name,
                        'sale_count' => 0,
                        'total' => 0.0,
                        'affects_cash_drawer' => $code === Sale::PAYMENT_CASH,
                    ];
                }
                $amount = (float) $payment->amount;
                $refundShare = $total > 0 ? (float) $sale->refunded_amount * $amount / $total : 0.0;
                $grouped[$code]['sale_count']++;
                $grouped[$code]['total'] += max(0, $amount - $refundShare);
            }
        }

        return array_values(collect($grouped)
            ->sortBy(fn (array $row): string => $row['affects_cash_drawer'] ? '0'.$row['name'] : '1'.$row['name'])
            ->map(fn (array $row): array => [
                ...$row,
                'total_formatted' => CashierShift::formatRupiah($row['total']),
            ])
            ->all());
    }
}
