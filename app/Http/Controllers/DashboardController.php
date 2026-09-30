<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Resources\LowStockResource;
use App\Http\Resources\RecentSaleResource;
use App\Http\Resources\ShiftReportResource;
use App\Models\CashierShift;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $today = Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');
        $sales = Sale::query()
            ->with(['cashier', 'payments'])
            ->notVoided()
            ->localDateBetween('completed_at', $today, $today)
            ->latest('completed_at')
            ->get();
        $netSales = (float) $sales->sum('net_total');
        $transactionCount = $sales->count();
        $openShifts = CashierShift::query()
            ->with(['cashier', 'posMachine'])
            ->withCashTotals()
            ->open()
            ->orderBy('opened_at')
            ->get();

        return Inertia::render('Dashboard', [
            'summary' => [
                'net_sales' => CashierShift::formatRupiah($netSales),
                'transaction_count' => $transactionCount,
                'average_sale' => CashierShift::formatRupiah($transactionCount > 0 ? $netSales / $transactionCount : 0),
                'low_stock_count' => InventoryBalance::query()->needsRestock()->count(),
                'product_count' => Product::query()->active()->count(),
            ],
            'recentSales' => RecentSaleResource::collection($sales->take(6))->resolve($request),
            'lowStock' => LowStockResource::collection(
                InventoryBalance::query()->with('product')->needsRestock()->orderBy('quantity')->limit(6)->get(),
            )->resolve($request),
            'openShifts' => ShiftReportResource::collection($openShifts)->resolve($request),
            'shiftSales' => RecentSaleResource::collection(
                Sale::query()
                    ->with(['cashier', 'payments'])
                    ->inShifts($openShifts)
                    ->notVoided()
                    ->latest('completed_at')
                    ->limit(8)
                    ->get()
            )->resolve($request),
        ]);
    }
}
