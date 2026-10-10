<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Support\Reports\ReportContext;

final class GrossProfitReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $sold = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.business_id', $context['business_id'])
            ->whereIn('sales.location_id', $context['location_ids'])
            ->whereBetween('sales.local_date', [$context['from'], $context['to']])
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->whereNull('sales.deleted_at')
            ->selectRaw('sales.local_date, COALESCE(SUM(sale_items.net_subtotal), 0) as revenue, COALESCE(SUM(sale_items.cost_total), 0) as cost')
            ->groupBy('sales.local_date')
            ->get()
            ->keyBy(fn ($row): string => (string) $row->local_date);

        $returned = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.business_id', $context['business_id'])
            ->whereIn('sale_returns.location_id', $context['location_ids'])
            ->whereBetween('sale_returns.local_date', [$context['from'], $context['to']])
            ->where('sale_returns.status', SaleReturn::STATUS_COMPLETED)
            ->where('sale_returns.type', SaleReturn::TYPE_RETURN)
            ->whereNull('sale_returns.deleted_at')
            ->selectRaw("sale_returns.local_date, COALESCE(SUM(sale_return_items.refund_amount), 0) as refunded, COALESCE(SUM(CASE WHEN sale_return_items.disposition = 'sellable' THEN sale_return_items.cost_total ELSE 0 END), 0) as reversed_cost")
            ->groupBy('sale_returns.local_date')
            ->get()
            ->keyBy(fn ($row): string => (string) $row->local_date);

        $buckets = $this->reports->dayBuckets($context['from'], $context['to']);
        $revenueSeries = [];
        $profitSeries = [];
        $rows = [];
        $totalRevenue = 0.0;
        $totalCost = 0.0;
        foreach ($buckets['keys'] as $index => $date) {
            $sale = $sold->get($date);
            $return = $returned->get($date);
            $netRevenue = (float) ($sale->revenue ?? 0) - (float) ($return->refunded ?? 0);
            $netCost = (float) ($sale->cost ?? 0) - (float) ($return->reversed_cost ?? 0);
            $profit = $netRevenue - $netCost;
            $margin = $netRevenue != 0.0 ? $profit / $netRevenue * 100 : 0.0;
            $totalRevenue += $netRevenue;
            $totalCost += $netCost;
            $revenueSeries[] = $netRevenue;
            $profitSeries[] = $profit;
            $rows[] = [
                'date' => $buckets['labels'][$index],
                'net_sales' => $this->reports->money($netRevenue),
                'net_cost' => $this->reports->money($netCost),
                'gross_profit' => $this->reports->money($profit),
                'margin' => $this->reports->percentage($margin),
            ];
        }

        $grossProfit = $totalRevenue - $totalCost;
        $margin = $totalRevenue != 0.0 ? $grossProfit / $totalRevenue * 100 : 0.0;

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'net_sales', 'label' => 'Penjualan neto', 'value' => $this->reports->money($totalRevenue), 'value_raw' => $totalRevenue, 'icon' => 'TrendingUp'],
                ['key' => 'net_cost', 'label' => 'HPP neto', 'value' => $this->reports->money($totalCost), 'value_raw' => $totalCost, 'icon' => 'PackageCheck'],
                ['key' => 'gross_profit', 'label' => 'Laba kotor', 'value' => $this->reports->money($grossProfit), 'value_raw' => $grossProfit, 'icon' => 'BadgeDollarSign'],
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
                    ['key' => 'gross_profit', 'label' => 'Laba kotor', 'align' => 'right'],
                    ['key' => 'margin', 'label' => 'Margin', 'align' => 'right'],
                ],
                'rows' => $rows,
            ],
        ];
    }
}
