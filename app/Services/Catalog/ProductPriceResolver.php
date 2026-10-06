<?php

namespace App\Services\Catalog;

use App\Models\ProductPrice;
use App\Models\ProductUnit;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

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
        $prices = $unit->relationLoaded('prices')
            ? $unit->prices
            : $unit->prices()
                ->whereNull('product_prices.deleted_at')
                ->where('is_active', true)
                ->where(fn ($period) => $period->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
                ->where(fn ($period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $at))
                ->where(fn ($scope) => $scope->whereNull('location_id')->when($locationId !== null, fn ($query) => $query->orWhere('location_id', $locationId)))
                ->get();

        return $prices
            ->filter(fn (ProductPrice $price): bool => $price->price_type === 'retail' && $price->isEffectiveAt($at))
            ->values();
    }

    /** @param Collection<int, ProductPrice> $prices */
    private function single(Collection $prices): ?ProductPrice
    {
        if ($prices->count() > 1) {
            throw ValidationException::withMessages(['price' => 'Jadwal harga tumpang tindih. Periksa riwayat harga produk.']);
        }

        return $prices->first();
    }
}
