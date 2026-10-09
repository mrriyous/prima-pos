<?php

namespace App\Services\Catalog;

use App\Models\ProductPrice;
use App\Models\ProductUnit;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ProductPriceResolver
{
    /**
     * The price a location pays: its own price, else a non-main all-location price, else the main price.
     */
    public function resolve(ProductUnit $unit, ?int $locationId, ?CarbonInterface $at = null): ?ProductPrice
    {
        $effective = $this->effective($unit, $locationId, $at ?? now());
        $shared = $effective->whereNull('location_id');

        return ($locationId === null ? null : $this->single($effective->where('location_id', $locationId)))
            ?? $this->single($shared->reject(fn (ProductPrice $price): bool => $price->is_main_price))
            ?? $this->single($shared->filter(fn (ProductPrice $price): bool => $price->is_main_price));
    }

    /**
     * Prices that apply now or later at a location, in resolve() priority order, so the
     * first one effective at any moment is the price resolve() returns at that moment.
     *
     * @return Collection<int, ProductPrice>
     */
    public function schedule(ProductUnit $unit, ?int $locationId): Collection
    {
        $rank = fn (ProductPrice $price): int => match (true) {
            $price->location_id !== null => 2,
            ! $price->is_main_price => 1,
            default => 0,
        };

        return $unit->resolvablePrices
            ->filter(fn (ProductPrice $price): bool => $price->location_id === null || $price->location_id === $locationId)
            ->sort(fn (ProductPrice $left, ProductPrice $right): int => [$rank($right), $right->starts_at?->getTimestamp() ?? 0, $right->id]
                <=> [$rank($left), $left->starts_at?->getTimestamp() ?? 0, $left->id])
            ->values();
    }

    public function standard(ProductUnit $unit, ?CarbonInterface $at = null): ?ProductPrice
    {
        return $this->resolve($unit, null, $at);
    }

    public function main(ProductUnit $unit, ?CarbonInterface $at = null): ?ProductPrice
    {
        return $this->single($this->effective($unit, null, $at ?? now())
            ->filter(fn (ProductPrice $price): bool => $price->location_id === null && $price->is_main_price));
    }

    /** @return Collection<int, ProductPrice> */
    private function effective(ProductUnit $unit, ?int $locationId, CarbonInterface $at): Collection
    {
        $prices = $unit->relationLoaded('resolvablePrices') && $at->gte(now()->subSecond())
            ? $unit->resolvablePrices
            : $unit->prices()
                ->where('is_active', true)
                ->where(fn ($period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $at))
                ->where(fn ($period) => $period->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
                ->where(fn ($scope) => $scope->whereNull('location_id')->when($locationId !== null, fn ($query) => $query->orWhere('location_id', $locationId)))
                ->get();

        return $prices
            ->filter(fn (ProductPrice $price): bool => $price->isEffectiveAt($at))
            ->values();
    }

    /** @param Collection<int, ProductPrice> $prices */
    private function single(Collection $prices): ?ProductPrice
    {
        return $prices->sort(function (ProductPrice $left, ProductPrice $right): int {
            $byStart = ($right->starts_at?->getTimestamp() ?? 0) <=> ($left->starts_at?->getTimestamp() ?? 0);

            return $byStart !== 0 ? $byStart : $right->id <=> $left->id;
        })->first();
    }
}
