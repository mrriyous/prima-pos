<?php

namespace App\Support\Reports;

use App\Models\CashierShift;
use App\Models\Location;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Scopes\LocationScope;
use App\Support\NumberFormat;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class ReportContext
{
    /**
     * @param  array{from: string, to: string, location_id: int|null, location_ids: list<int>, location_label: string}  $filters
     * @return array<string, mixed>
     */
    public function resolve(array $filters): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $filters['from'])->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', $filters['to'])->endOfDay();

        return [
            ...$filters,
            'business_id' => (int) app(TenantContext::class)->businessId(),
            'locations' => Location::query()->whereIn('id', $filters['location_ids'])->get(['id', 'name', 'timezone_offset']),
            'meta' => [
                'from' => $filters['from'],
                'to' => $filters['to'],
                'period_label' => $from->isSameDay($to)
                    ? $from->translatedFormat('d F Y')
                    : $from->translatedFormat('d M Y').' – '.$to->translatedFormat('d M Y'),
                'location_id' => $filters['location_id'],
                'location_label' => $filters['location_label'],
            ],
        ];
    }

    /** @param array<string, mixed> $context */
    public function sales(array $context): Builder
    {
        return Sale::query()
            ->withoutGlobalScope(LocationScope::class)
            ->whereIn('location_id', $context['location_ids'])
            ->whereBetween('local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->notVoided();
    }

    /** @param array<string, mixed> $context */
    public function returns(array $context, bool $includeVoids = false): Builder
    {
        $query = SaleReturn::query()
            ->withoutGlobalScope(LocationScope::class)
            ->whereIn('location_id', $context['location_ids'])
            ->where('status', SaleReturn::STATUS_COMPLETED)
            ->whereBetween('local_date', [$context['from'], $context['to'].' 23:59:59']);

        if (! $includeVoids) {
            $query->where('type', SaleReturn::TYPE_RETURN);
        }

        return $query;
    }

    /** @param array<string, mixed> $context */
    public function closedShifts(array $context): Builder
    {
        $query = CashierShift::query()
            ->withoutGlobalScope(LocationScope::class)
            ->whereIn('location_id', $context['location_ids'])
            ->closed()
            ->whereNotNull('closed_at');

        return $query->where(function (Builder $outer) use ($context): void {
            foreach ($context['locations'] as $location) {
                $start = Carbon::parse($context['from'].' 00:00:00', 'UTC')->subMinutes((int) $location->timezone_offset);
                $end = Carbon::parse($context['to'].' 23:59:59.999999', 'UTC')->subMinutes((int) $location->timezone_offset);
                $outer->orWhere(function (Builder $atLocation) use ($location, $start, $end): void {
                    $atLocation->where('location_id', $location->id)->whereBetween('closed_at', [$start, $end]);
                });
            }
        });
    }

    /** @return array{keys: list<string>, labels: list<string>} */
    public function dayBuckets(string $from, string $to): array
    {
        $keys = [];
        $labels = [];
        $cursor = Carbon::createFromFormat('Y-m-d', $from);
        $end = Carbon::createFromFormat('Y-m-d', $to);

        while ($cursor->lte($end) && count($keys) < 366) {
            $keys[] = $cursor->toDateString();
            $labels[] = $cursor->translatedFormat('d M');
            $cursor->addDay();
        }

        return ['keys' => $keys, 'labels' => $labels];
    }

    public function money(float|int|string|null $amount): string
    {
        return CashierShift::formatRupiah($amount);
    }

    public function quantity(float|int|string|null $quantity): string
    {
        return NumberFormat::quantity($quantity);
    }

    public function percentage(float $value): string
    {
        return number_format($value, 1, ',', '.').'%';
    }
}
