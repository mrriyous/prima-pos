<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Support\Reports\ReportContext;
use Illuminate\Support\Carbon;

final class SalesSummaryReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $sales = $this->reports->sales($context);
        $returns = $this->reports->returns($context);

        $totals = (clone $sales)->selectRaw('COUNT(*) as transaction_count, COALESCE(SUM(gross_subtotal), 0) as gross_sales, COALESCE(SUM(discount), 0) as discounts, COALESCE(SUM(total), 0) as sales')->first();
        $returnTotal = (float) (clone $returns)->sum('total_amount');
        $transactionCount = (int) ($totals->transaction_count ?? 0);
        $grossSales = (float) ($totals->gross_sales ?? 0);
        $discounts = (float) ($totals->discounts ?? 0);
        $salesAfterDiscount = (float) ($totals->sales ?? 0);
        $netSales = $salesAfterDiscount - $returnTotal;

        $salesByDay = (clone $sales)
            ->selectRaw('local_date, COUNT(*) as transaction_count, COALESCE(SUM(gross_subtotal), 0) as gross_sales, COALESCE(SUM(discount), 0) as discounts, COALESCE(SUM(total), 0) as sales')
            ->groupBy('local_date')
            ->get()
            ->keyBy(fn ($row): string => Carbon::parse($row->local_date)->toDateString());
        $returnsByDay = (clone $returns)
            ->selectRaw('local_date, COALESCE(SUM(total_amount), 0) as returns')
            ->groupBy('local_date')
            ->get()
            ->keyBy(fn ($row): string => Carbon::parse($row->local_date)->toDateString());

        $buckets = $this->reports->dayBuckets($context['from'], $context['to']);
        $netSeries = [];
        $rows = [];
        foreach ($buckets['keys'] as $index => $date) {
            $sale = $salesByDay->get($date);
            $return = $returnsByDay->get($date);
            $dayGross = (float) ($sale->gross_sales ?? 0);
            $dayDiscount = (float) ($sale->discounts ?? 0);
            $dayReturns = (float) ($return->returns ?? 0);
            $dayNet = (float) ($sale->sales ?? 0) - $dayReturns;
            $netSeries[] = $dayNet;
            $rows[] = [
                'date' => $buckets['labels'][$index],
                'transactions' => (int) ($sale->transaction_count ?? 0),
                'gross_sales' => $this->reports->money($dayGross),
                'discounts' => $this->reports->money($dayDiscount),
                'returns' => $this->reports->money($dayReturns),
                'net_sales' => $this->reports->money($dayNet),
            ];
        }

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'net_sales', 'label' => 'Penjualan neto', 'value' => $this->reports->money($netSales), 'value_raw' => $netSales, 'icon' => 'TrendingUp'],
                ['key' => 'gross_sales', 'label' => 'Penjualan bruto', 'value' => $this->reports->money($grossSales), 'value_raw' => $grossSales, 'icon' => 'ReceiptText'],
                ['key' => 'discounts', 'label' => 'Diskon', 'value' => $this->reports->money($discounts), 'value_raw' => $discounts, 'icon' => 'BadgePercent'],
                ['key' => 'returns', 'label' => 'Retur', 'value' => $this->reports->money($returnTotal), 'value_raw' => $returnTotal, 'icon' => 'Undo2'],
                ['key' => 'transactions', 'label' => 'Transaksi', 'value' => number_format($transactionCount, 0, ',', '.'), 'value_raw' => $transactionCount, 'icon' => 'ShoppingCart'],
                ['key' => 'average_sale', 'label' => 'Rata-rata transaksi', 'value' => $this->reports->money($transactionCount > 0 ? $salesAfterDiscount / $transactionCount : 0), 'value_raw' => $transactionCount > 0 ? $salesAfterDiscount / $transactionCount : 0, 'icon' => 'Calculator'],
            ],
            'chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [['label' => 'Penjualan neto', 'data' => $netSeries, 'color' => '#059669']],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'date', 'label' => 'Tanggal', 'align' => 'left'],
                    ['key' => 'transactions', 'label' => 'Transaksi', 'align' => 'right'],
                    ['key' => 'gross_sales', 'label' => 'Bruto', 'align' => 'right'],
                    ['key' => 'discounts', 'label' => 'Diskon', 'align' => 'right'],
                    ['key' => 'returns', 'label' => 'Retur', 'align' => 'right'],
                    ['key' => 'net_sales', 'label' => 'Neto', 'align' => 'right'],
                ],
                'rows' => $rows,
            ],
        ];
    }
}
