<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Models\CashierShift;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\Sale;
use App\Services\ShiftReportService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly ShiftReportService $shiftReports) {}

    public function __invoke(): Response
    {
        $today = Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');
        [$start, $end] = Timezone::localDayToUtcRange($today);
        $sales = Sale::query()
            ->with('cashier')
            ->whereBetween('completed_at', [$start, $end])
            ->where('status', '!=', Sale::STATUS_VOIDED)
            ->latest('completed_at')
            ->get();
        $netSales = (float) $sales->sum(fn (Sale $sale): float => (float) $sale->total - (float) $sale->refunded_amount);
        $transactionCount = $sales->count();

        $lowStockQuery = InventoryBalance::query()
            ->with('product')
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->whereColumn('inventory_balances.quantity', '<=', 'products.minimum_stock');
        $lowStockCount = (clone $lowStockQuery)->count();
        $lowStock = $lowStockQuery
            ->orderBy('inventory_balances.quantity')
            ->limit(6)
            ->get(['inventory_balances.*'])
            ->map(fn (InventoryBalance $balance): array => [
                'id' => $balance->id,
                'product' => $balance->product->name,
                'sku' => $balance->product->sku,
                'quantity' => (float) $balance->quantity,
                'unit' => $balance->product->unit,
                'minimum_stock' => (float) $balance->product->minimum_stock,
            ]);

        return Inertia::render('Dashboard', [
            'summary' => [
                'net_sales' => CashierShift::formatRupiah($netSales),
                'transaction_count' => $transactionCount,
                'average_sale' => CashierShift::formatRupiah($transactionCount > 0 ? $netSales / $transactionCount : 0),
                'low_stock_count' => $lowStockCount,
                'product_count' => Product::query()->where('is_active', true)->count(),
            ],
            'recentSales' => $sales->take(6)->map(fn (Sale $sale): array => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'cashier' => $sale->cashier->name,
                'payment_method' => $this->paymentLabel($sale->payment_method),
                'total' => CashierShift::formatRupiah((float) $sale->total - (float) $sale->refunded_amount),
                'completed_at' => $sale->formatLocalTime('completed_at', 'H:i'),
                'status_label' => $sale->status_label,
            ])->values(),
            'lowStock' => $lowStock,
            ...$this->shiftReports->dashboardSnapshot(),
        ]);
    }

    private function paymentLabel(string $method): string
    {
        return match ($method) {
            Sale::PAYMENT_CASH => 'Tunai',
            Sale::PAYMENT_QRIS => 'QRIS',
            default => 'Transfer',
        };
    }
}
