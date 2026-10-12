<?php

namespace App\Services\Shifts\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\CashierShift;
use App\Support\Reports\ReportContext;
use Illuminate\Support\Carbon;

final class ShiftCashReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $locationOffsets = $context['locations']->pluck('timezone_offset', 'id');
        $shifts = $this->reports->closedShifts($context)
            ->latest('closed_at')
            ->limit(100)
            ->get();
        $expected = (float) $shifts->sum(fn (CashierShift $shift): float => (float) $shift->expected_closing_balance);
        $counted = (float) $shifts->sum(fn (CashierShift $shift): float => (float) $shift->closing_counted_balance);
        $difference = (float) $shifts->sum(fn (CashierShift $shift): float => (float) $shift->difference);
        $withDifference = $shifts->filter(fn (CashierShift $shift): bool => abs((float) $shift->difference) >= 0.5)->count();

        $daily = [];
        foreach ($shifts as $shift) {
            $offset = (int) ($locationOffsets->get($shift->location_id) ?? 420);
            $date = $shift->closed_at?->copy()->utc()->addMinutes($offset)->toDateString();
            if ($date === null) {
                continue;
            }
            $daily[$date] ??= ['expected' => 0.0, 'counted' => 0.0];
            $daily[$date]['expected'] += (float) $shift->expected_closing_balance;
            $daily[$date]['counted'] += (float) $shift->closing_counted_balance;
        }

        $buckets = $this->reports->dayBuckets($context['from'], $context['to']);
        $expectedSeries = [];
        $countedSeries = [];
        foreach ($buckets['keys'] as $date) {
            $expectedSeries[] = (float) ($daily[$date]['expected'] ?? 0);
            $countedSeries[] = (float) ($daily[$date]['counted'] ?? 0);
        }

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'closed_shifts', 'label' => 'Shift ditutup', 'value' => number_format($shifts->count(), 0, ',', '.'), 'value_raw' => $shifts->count(), 'icon' => 'ClockCheck'],
                ['key' => 'expected_cash', 'label' => 'Kas seharusnya', 'value' => $this->reports->money($expected), 'value_raw' => $expected, 'icon' => 'WalletCards'],
                ['key' => 'counted_cash', 'label' => 'Kas terhitung', 'value' => $this->reports->money($counted), 'value_raw' => $counted, 'icon' => 'BadgeDollarSign'],
                ['key' => 'difference', 'label' => 'Selisih kas', 'value' => $this->reports->money($difference), 'value_raw' => $difference, 'icon' => 'Scale'],
                ['key' => 'variance_shifts', 'label' => 'Shift berselisih', 'value' => number_format($withDifference, 0, ',', '.'), 'value_raw' => $withDifference, 'icon' => 'TriangleAlert'],
            ],
            'chart' => [
                'type' => 'line',
                'labels' => $buckets['labels'],
                'datasets' => [
                    ['label' => 'Kas seharusnya', 'data' => $expectedSeries, 'color' => '#059669'],
                    ['label' => 'Kas terhitung', 'data' => $countedSeries, 'color' => '#d97706'],
                ],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'closed_at', 'label' => 'Ditutup', 'align' => 'left'],
                    ['key' => 'location', 'label' => 'Lokasi', 'align' => 'left'],
                    ['key' => 'cashier', 'label' => 'Kasir', 'align' => 'left'],
                    ['key' => 'machine', 'label' => 'Mesin POS', 'align' => 'left'],
                    ['key' => 'expected', 'label' => 'Seharusnya', 'align' => 'right'],
                    ['key' => 'counted', 'label' => 'Terhitung', 'align' => 'right'],
                    ['key' => 'difference', 'label' => 'Selisih', 'align' => 'right'],
                ],
                'rows' => $shifts->map(function (CashierShift $shift) use ($locationOffsets): array {
                    $offset = (int) ($locationOffsets->get($shift->location_id) ?? 420);
                    $closedAt = $shift->closed_at === null
                        ? null
                        : Carbon::parse($shift->closed_at)->utc()->addMinutes($offset);

                    return [
                        'closed_at' => $closedAt?->translatedFormat('d M Y, H:i') ?? '—',
                        'location' => $shift->location_name ?: '—',
                        'cashier' => $shift->cashier_name ?: '—',
                        'machine' => $shift->pos_machine_name ?: $shift->pos_machine_code ?: '—',
                        'expected' => $this->reports->money($shift->expected_closing_balance),
                        'counted' => $shift->isCashUncounted() ? 'Tidak dihitung' : $this->reports->money($shift->closing_counted_balance),
                        'difference' => $shift->isCashUncounted() ? 'Tidak dihitung' : $this->reports->money($shift->difference),
                    ];
                })->all(),
                'note' => $shifts->count() >= 100 ? 'Menampilkan 100 Shift terbaru dalam periode.' : null,
            ],
        ];
    }
}
