<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\SaleReturn;
use App\Support\Reports\ReportContext;
use Illuminate\Support\Carbon;

final class ReturnsAndVoidsReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $base = $this->reports->returns($context, includeVoids: true);
        $returnCount = (int) (clone $base)->where('type', SaleReturn::TYPE_RETURN)->count();
        $returnAmount = (float) (clone $base)->where('type', SaleReturn::TYPE_RETURN)->sum('total_amount');
        $voidCount = (int) (clone $base)->where('type', SaleReturn::TYPE_VOID)->count();
        $voidAmount = (float) (clone $base)->where('type', SaleReturn::TYPE_VOID)->sum('total_amount');
        $itemCount = (int) (clone $base)->withCount('items')->get()->sum('items_count');

        $daily = (clone $base)
            ->selectRaw('local_date, type, COALESCE(SUM(total_amount), 0) as amount')
            ->groupBy('local_date', 'type')
            ->get()
            ->groupBy(fn ($row): string => Carbon::parse($row->local_date)->toDateString());
        $buckets = $this->reports->dayBuckets($context['from'], $context['to']);
        $returnSeries = [];
        $voidSeries = [];
        foreach ($buckets['keys'] as $date) {
            $rows = $daily->get($date, collect());
            $returnSeries[] = (float) ($rows->firstWhere('type', SaleReturn::TYPE_RETURN)?->amount ?? 0);
            $voidSeries[] = (float) ($rows->firstWhere('type', SaleReturn::TYPE_VOID)?->amount ?? 0);
        }

        $documents = (clone $base)
            ->withCount('items')
            ->latest('processed_at')
            ->limit(100)
            ->get();

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'return_amount', 'label' => 'Nilai retur', 'value' => $this->reports->money($returnAmount), 'value_raw' => $returnAmount, 'icon' => 'Undo2'],
                ['key' => 'return_count', 'label' => 'Dokumen retur', 'value' => number_format($returnCount, 0, ',', '.'), 'value_raw' => $returnCount, 'icon' => 'ReceiptText'],
                ['key' => 'void_amount', 'label' => 'Nilai pembatalan', 'value' => $this->reports->money($voidAmount), 'value_raw' => $voidAmount, 'icon' => 'Ban'],
                ['key' => 'void_count', 'label' => 'Dokumen pembatalan', 'value' => number_format($voidCount, 0, ',', '.'), 'value_raw' => $voidCount, 'icon' => 'FileX2'],
                ['key' => 'items', 'label' => 'Baris barang', 'value' => number_format($itemCount, 0, ',', '.'), 'value_raw' => $itemCount, 'icon' => 'PackageOpen'],
            ],
            'chart' => [
                'type' => 'bar',
                'labels' => $buckets['labels'],
                'datasets' => [
                    ['label' => 'Retur', 'data' => $returnSeries, 'color' => '#d97706'],
                    ['label' => 'Pembatalan', 'data' => $voidSeries, 'color' => '#dc2626'],
                ],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'date', 'label' => 'Tanggal', 'align' => 'left'],
                    ['key' => 'number', 'label' => 'Nomor dokumen', 'align' => 'left'],
                    ['key' => 'invoice', 'label' => 'Invoice asal', 'align' => 'left'],
                    ['key' => 'type', 'label' => 'Jenis', 'align' => 'left'],
                    ['key' => 'cashier', 'label' => 'Diproses oleh', 'align' => 'left'],
                    ['key' => 'items', 'label' => 'Barang', 'align' => 'right'],
                    ['key' => 'amount', 'label' => 'Nilai', 'align' => 'right'],
                ],
                'rows' => $documents->map(fn (SaleReturn $return): array => [
                    'date' => $return->local_date?->translatedFormat('d M Y') ?? '—',
                    'number' => $return->receipt_number ?: '—',
                    'invoice' => $return->original_invoice_number ?: '—',
                    'type' => $return->type_label,
                    'cashier' => $return->cashier_name ?: $return->processor?->name ?: '—',
                    'items' => $return->items_count,
                    'amount' => $this->reports->money($return->total_amount),
                ])->all(),
                'note' => $documents->count() >= 100 ? 'Menampilkan 100 dokumen terbaru. Ekspor CSV memuat data pada tampilan ini.' : null,
            ],
        ];
    }
}
