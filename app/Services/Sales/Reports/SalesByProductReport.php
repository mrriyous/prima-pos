<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Support\Reports\ReportContext;

final class SalesByProductReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $sold = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.business_id', $context['business_id'])
            ->whereIn('sales.location_id', $context['location_ids'])
            ->whereBetween('sales.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->whereNull('sales.deleted_at')
            ->selectRaw('sale_items.product_id, MAX(sale_items.product_name) as product_name, MAX(sale_items.product_sku) as product_sku, COALESCE(SUM(sale_items.quantity_in_base_unit), 0) as sold_quantity, COALESCE(SUM(sale_items.net_subtotal), 0) as sales')
            ->groupBy('sale_items.product_id')
            ->get()
            ->keyBy('product_id');

        $returned = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.business_id', $context['business_id'])
            ->whereIn('sale_returns.location_id', $context['location_ids'])
            ->whereBetween('sale_returns.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sale_returns.status', SaleReturn::STATUS_COMPLETED)
            ->where('sale_returns.type', SaleReturn::TYPE_RETURN)
            ->whereNull('sale_returns.deleted_at')
            ->selectRaw('sale_return_items.product_id, MAX(sale_return_items.product_name) as product_name, MAX(sale_return_items.product_sku) as product_sku, COALESCE(SUM(sale_return_items.base_quantity), 0) as returned_quantity, COALESCE(SUM(sale_return_items.refund_amount), 0) as returns')
            ->groupBy('sale_return_items.product_id')
            ->get()
            ->keyBy('product_id');

        $productIds = $sold->keys()->merge($returned->keys())->unique()->values();
        $units = Product::query()->withTrashed()->whereIn('id', $productIds)->pluck('unit', 'id');
        $rows = $productIds->map(function ($productId) use ($sold, $returned, $units): array {
            $sale = $sold->get($productId);
            $return = $returned->get($productId);
            $sales = (float) ($sale->sales ?? 0);
            $returns = (float) ($return->returns ?? 0);
            $soldQuantity = (float) ($sale->sold_quantity ?? 0);
            $returnedQuantity = (float) ($return->returned_quantity ?? 0);

            return [
                'product_name' => (string) ($sale->product_name ?? $return->product_name ?? 'Produk'),
                'product_sku' => (string) ($sale->product_sku ?? $return->product_sku ?? '—'),
                'unit' => (string) ($units->get($productId) ?? 'unit'),
                'sold_quantity_raw' => $soldQuantity,
                'returned_quantity_raw' => $returnedQuantity,
                'net_quantity_raw' => $soldQuantity - $returnedQuantity,
                'sales_raw' => $sales,
                'returns_raw' => $returns,
                'net_sales_raw' => $sales - $returns,
            ];
        })->sortByDesc('net_sales_raw')->values();

        $totalSales = (float) $rows->sum('sales_raw');
        $totalReturns = (float) $rows->sum('returns_raw');
        $netQuantity = (float) $rows->sum('net_quantity_raw');
        $topProduct = $rows->first();
        $tableRows = $rows->map(fn (array $row): array => [
            'product' => $row['product_name'],
            'sku' => $row['product_sku'],
            'sold' => $this->reports->quantity($row['sold_quantity_raw']).' '.$row['unit'],
            'returned' => $this->reports->quantity($row['returned_quantity_raw']).' '.$row['unit'],
            'net_quantity' => $this->reports->quantity($row['net_quantity_raw']).' '.$row['unit'],
            'net_sales' => $this->reports->money($row['net_sales_raw']),
        ])->all();

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'net_sales', 'label' => 'Penjualan produk neto', 'value' => $this->reports->money($totalSales - $totalReturns), 'value_raw' => $totalSales - $totalReturns, 'icon' => 'TrendingUp'],
                ['key' => 'net_quantity', 'label' => 'Kuantitas dasar neto', 'value' => $this->reports->quantity($netQuantity), 'value_raw' => $netQuantity, 'icon' => 'Boxes'],
                ['key' => 'products', 'label' => 'Produk bergerak', 'value' => number_format($rows->count(), 0, ',', '.'), 'value_raw' => $rows->count(), 'icon' => 'Package'],
                ['key' => 'top_product', 'label' => 'Produk teratas', 'value' => $topProduct['product_name'] ?? '—', 'value_raw' => (float) ($topProduct['net_sales_raw'] ?? 0), 'icon' => 'Trophy', 'hint' => isset($topProduct['net_sales_raw']) ? $this->reports->money($topProduct['net_sales_raw']) : null],
            ],
            'chart' => [
                'type' => 'bar',
                'labels' => $rows->take(10)->pluck('product_name')->all(),
                'datasets' => [['label' => 'Penjualan neto', 'data' => $rows->take(10)->pluck('net_sales_raw')->map(fn ($value): float => (float) $value)->all(), 'color' => '#059669']],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'product', 'label' => 'Produk', 'align' => 'left'],
                    ['key' => 'sku', 'label' => 'SKU', 'align' => 'left'],
                    ['key' => 'sold', 'label' => 'Terjual', 'align' => 'right'],
                    ['key' => 'returned', 'label' => 'Diretur', 'align' => 'right'],
                    ['key' => 'net_quantity', 'label' => 'Neto', 'align' => 'right'],
                    ['key' => 'net_sales', 'label' => 'Omzet neto', 'align' => 'right'],
                ],
                'rows' => $tableRows,
            ],
        ];
    }
}
