<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\InventoryCostShortfall;
use App\Models\InventoryTransactionLine;
use App\Models\Location;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Support\Reports\ReportContext;
use Carbon\Carbon;

final class GrossProfitReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $base = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.business_id', $context['business_id'])
            ->whereIn('sales.location_id', $context['location_ids'])
            ->whereBetween('sales.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->whereNull('sales.deleted_at');
        $pending = (clone $base)->where('sale_items.costing_status', 'pending')->count();
        $allSalesRevenue = (float) (clone $base)->sum('sale_items.net_subtotal');
        $provisional = (clone $base)->where('sale_items.costing_status', 'provisional')->count();
        $sold = (clone $base)->where('sale_items.stock_processed', true)
            ->selectRaw('sales.local_date, COALESCE(SUM(sale_items.net_subtotal), 0) as revenue, COALESCE(SUM(sale_items.cost_total), 0) as cost, COALESCE(SUM(sale_items.merchandise_cost_total), 0) as merchandise_cost, COALESCE(SUM(sale_items.delivery_cost_total), 0) as delivery_cost')
            ->groupBy('sales.local_date')
            ->toBase()
            ->get()
            ->keyBy(fn ($row): string => Carbon::parse($row->local_date)->toDateString());

        $returned = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.business_id', $context['business_id'])
            ->whereIn('sale_returns.location_id', $context['location_ids'])
            ->whereBetween('sale_returns.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sale_returns.status', SaleReturn::STATUS_COMPLETED)
            ->where('sale_returns.type', SaleReturn::TYPE_RETURN)
            ->whereNull('sale_returns.deleted_at')
            ->selectRaw("sale_returns.local_date, COALESCE(SUM(sale_return_items.refund_amount), 0) as refunded, COALESCE(SUM(CASE WHEN sale_return_items.disposition = 'sellable' THEN sale_return_items.cost_total ELSE 0 END), 0) as reversed_cost, COALESCE(SUM(CASE WHEN sale_return_items.disposition = 'sellable' THEN sale_return_items.merchandise_cost_total ELSE 0 END), 0) as merchandise_reversed, COALESCE(SUM(CASE WHEN sale_return_items.disposition = 'sellable' THEN sale_return_items.delivery_cost_total ELSE 0 END), 0) as delivery_reversed")
            ->groupBy('sale_returns.local_date')
            ->toBase()
            ->get()
            ->keyBy(fn ($row): string => Carbon::parse($row->local_date)->toDateString());

        $buckets = $this->reports->dayBuckets($context['from'], $context['to']);
        $offsets = Location::withoutGlobalScopes()->where('business_id', $context['business_id'])->pluck('timezone_offset', 'id');
        $corrections = [];
        $correctionLines = InventoryTransactionLine::query()
            ->join('inventory_transactions as movement', 'movement.id', '=', 'inventory_transaction_lines.inventory_transaction_id')
            ->join('inventory_locations as stock_location', 'stock_location.id', '=', 'movement.source_location_id')
            ->join('inventory_cost_shortfalls as shortfall', 'shortfall.id', '=', 'movement.reference_id')
            ->join('sale_items as original_item', 'original_item.id', '=', 'shortfall.sale_item_id')
            ->join('sales as original_sale', 'original_sale.id', '=', 'original_item.sale_id')
            ->where('movement.business_id', $context['business_id'])->where('movement.type', 'cost_correction')
            ->where('movement.reference_type', (new InventoryCostShortfall)->getMorphClass())
            ->whereNull('movement.deleted_at')->whereNull('original_sale.deleted_at')->where('original_sale.status', '!=', Sale::STATUS_VOIDED)
            ->whereIn('stock_location.location_id', $context['location_ids'])
            ->whereBetween('movement.occurred_at', [Carbon::parse($context['from'])->subDay(), Carbon::parse($context['to'])->addDays(2)])
            ->select('inventory_transaction_lines.*', 'movement.occurred_at as correction_at', 'stock_location.location_id as store_id')->toBase()->get();
        foreach ($correctionLines as $line) {
            $date = Carbon::parse($line->correction_at, 'UTC')->addMinutes((int) ($offsets[$line->store_id] ?? 0))->toDateString();
            $corrections[$date]['cost'] = ($corrections[$date]['cost'] ?? 0) - (float) $line->total_cost;
            $corrections[$date]['merchandise'] = ($corrections[$date]['merchandise'] ?? 0) - (float) $line->merchandise_cost_total;
            $corrections[$date]['delivery'] = ($corrections[$date]['delivery'] ?? 0) - (float) $line->delivery_cost_total;
        }
        $revenueSeries = [];
        $profitSeries = [];
        $rows = [];
        $totalRevenue = 0.0;
        $totalCost = 0.0;
        $totalMerchandise = $totalDelivery = 0.0;
        foreach ($buckets['keys'] as $index => $date) {
            $sale = $sold->get($date);
            $return = $returned->get($date);
            $netRevenue = (float) ($sale->revenue ?? 0) - (float) ($return->refunded ?? 0);
            $netCost = (float) ($sale->cost ?? 0) - (float) ($return->reversed_cost ?? 0) + ($corrections[$date]['cost'] ?? 0);
            $merchandise = (float) ($sale->merchandise_cost ?? 0) - (float) ($return->merchandise_reversed ?? 0) + ($corrections[$date]['merchandise'] ?? 0);
            $delivery = (float) ($sale->delivery_cost ?? 0) - (float) ($return->delivery_reversed ?? 0) + ($corrections[$date]['delivery'] ?? 0);
            $profit = $netRevenue - $netCost;
            $margin = $netRevenue != 0.0 ? $profit / $netRevenue * 100 : 0.0;
            $totalRevenue += $netRevenue;
            $totalCost += $netCost;
            $totalMerchandise += $merchandise;
            $totalDelivery += $delivery;
            $revenueSeries[] = $netRevenue;
            $profitSeries[] = $profit;
            $rows[] = [
                'date' => $buckets['labels'][$index],
                'net_sales' => $this->reports->money($netRevenue),
                'net_cost' => $this->reports->money($netCost),
                'merchandise_cost' => $this->reports->money($merchandise),
                'delivery_cost' => $this->reports->money($delivery),
                'margin_before_delivery' => $this->reports->money($netRevenue - $merchandise),
                'gross_profit' => $this->reports->money($profit),
                'margin' => $this->reports->percentage($margin),
            ];
        }

        $grossProfit = $totalRevenue - $totalCost;
        $margin = $totalRevenue != 0.0 ? $grossProfit / $totalRevenue * 100 : 0.0;

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'all_net_sales', 'label' => 'Seluruh penjualan neto', 'value' => $this->reports->money($allSalesRevenue - (float) $returned->sum('refunded')), 'value_raw' => $allSalesRevenue - (float) $returned->sum('refunded'), 'icon' => 'TrendingUp'],
                ['key' => 'pending_cost_items', 'label' => 'Item menunggu HPP (belum termasuk laba)', 'value' => (string) $pending, 'value_raw' => $pending, 'icon' => 'Clock'],
                ['key' => 'provisional_cost_items', 'label' => 'Item dengan HPP sementara', 'value' => (string) $provisional, 'value_raw' => $provisional, 'icon' => 'Clock'],
                ['key' => 'merchandise_cost', 'label' => 'HPP barang neto', 'value' => $this->reports->money($totalMerchandise), 'value_raw' => $totalMerchandise, 'icon' => 'PackageCheck'],
                ['key' => 'delivery_cost', 'label' => 'Pengiriman masuk teralokasi', 'value' => $this->reports->money($totalDelivery), 'value_raw' => $totalDelivery, 'icon' => 'PackageCheck'],
                ['key' => 'margin_before_delivery', 'label' => 'Margin sebelum pengiriman masuk', 'value' => $this->reports->money($totalRevenue - $totalMerchandise), 'value_raw' => $totalRevenue - $totalMerchandise, 'icon' => 'BadgeDollarSign'],
                ['key' => 'net_sales', 'label' => 'Penjualan dengan HPP tercatat', 'value' => $this->reports->money($totalRevenue), 'value_raw' => $totalRevenue, 'icon' => 'TrendingUp'],
                ['key' => 'net_cost', 'label' => 'HPP neto', 'value' => $this->reports->money($totalCost), 'value_raw' => $totalCost, 'icon' => 'PackageCheck'],
                ['key' => 'gross_profit', 'label' => $provisional > 0 ? 'Laba kotor sementara' : 'Laba kotor', 'value' => $this->reports->money($grossProfit), 'value_raw' => $grossProfit, 'icon' => 'BadgeDollarSign'],
                ['key' => 'margin', 'label' => 'Margin laba', 'value' => $this->reports->percentage($margin), 'value_raw' => $margin, 'icon' => 'Percent'],
            ],
            'chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [
                    ['label' => 'Penjualan neto', 'data' => $revenueSeries, 'color' => '#059669'],
                    ['label' => 'Laba kotor', 'data' => $profitSeries, 'color' => '#d97706'],
                ],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'date', 'label' => 'Tanggal', 'align' => 'left'],
                    ['key' => 'net_sales', 'label' => 'Penjualan neto', 'align' => 'right'],
                    ['key' => 'net_cost', 'label' => 'HPP neto', 'align' => 'right'],
                    ['key' => 'merchandise_cost', 'label' => 'HPP barang', 'align' => 'right'],
                    ['key' => 'delivery_cost', 'label' => 'Pengiriman masuk', 'align' => 'right'],
                    ['key' => 'gross_profit', 'label' => 'Laba kotor', 'align' => 'right'],
                    ['key' => 'margin', 'label' => 'Margin', 'align' => 'right'],
                ],
                'rows' => $rows,
            ],
        ];
    }
}
