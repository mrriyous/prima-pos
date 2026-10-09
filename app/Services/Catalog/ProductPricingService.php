<?php

namespace App\Services\Catalog;

use App\Models\Location;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductPricingService
{
    /**
     * Editing a price updates that row as entered. Sales keep their own unit prices,
     * so changing a period never rewrites past transactions.
     */
    public function update(ProductUnit $unit, ProductPrice $price, float $amount, float $amountWholesale, ?int $locationId, CarbonInterface $startsAt, ?CarbonInterface $endsAt, ?string $reason): ProductPrice
    {
        if ($price->product_unit_id !== $unit->id || $price->trashed()) {
            throw ValidationException::withMessages(['price' => 'Harga yang dipilih tidak ditemukan.']);
        }
        if ($price->is_main_price && $locationId !== null) {
            throw ValidationException::withMessages(['location_ids' => 'Harga utama berlaku untuk semua lokasi.']);
        }
        $this->assertLocationBelongsToProduct($unit, $locationId);

        $price->update([
            'location_id' => $locationId,
            'amount' => $amount,
            'amount_wholesale' => $amountWholesale,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'change_reason' => $reason,
            'is_active' => true,
        ]);
        $unit->unsetRelation('prices');
        $unit->unsetRelation('resolvablePrices');

        return $price;
    }

    /**
     * Main prices (all locations, set by editing the unit) and other prices each keep
     * their own timeline, so a temporary or scheduled price never ends the main price.
     */
    public function change(ProductUnit $unit, float $amount, float $amountWholesale, ?int $locationId, CarbonInterface $startsAt, ?CarbonInterface $endsAt, ?string $reason, ?User $actor, bool $main = false): ProductPrice
    {
        $this->assertLocationBelongsToProduct($unit, $locationId);
        $main = $main && $locationId === null;

        return DB::transaction(function () use ($unit, $amount, $amountWholesale, $locationId, $startsAt, $endsAt, $reason, $actor, $main): ProductPrice {
            $prices = $this->lockedScope($unit, $locationId, $main);
            $current = $prices->first(fn (ProductPrice $price): bool => $price->isEffectiveAt($startsAt));
            if ($endsAt === null && $current?->hasAmounts($amount, $amountWholesale)) {
                return $current;
            }

            $next = $prices
                ->filter(fn (ProductPrice $price): bool => $price->starts_at?->gt($startsAt) ?? false)
                ->sortBy('starts_at')
                ->first();

            if ($current) {
                $current->update([
                    'ends_at' => $startsAt,
                    'is_active' => $startsAt->isFuture(),
                ]);
            }

            $price = $unit->prices()->create([
                'location_id' => $locationId,
                'is_main_price' => $main,
                'amount' => $amount,
                'amount_wholesale' => $amountWholesale,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt ?? $next?->starts_at,
                'change_reason' => $reason,
                'created_by' => $actor?->id,
                'is_active' => true,
            ]);

            if ($endsAt !== null && $current !== null && ($next === null || $endsAt->lt($next->starts_at))) {
                $unit->prices()->create([
                    'location_id' => $locationId,
                    'is_main_price' => $main,
                    'amount' => $current->amount,
                    'amount_wholesale' => $current->amount_wholesale,
                    'starts_at' => $endsAt,
                    'ends_at' => $next?->starts_at,
                    'created_by' => $actor?->id,
                    'is_active' => true,
                ]);
            }

            $unit->unsetRelation('prices');
            $unit->unsetRelation('resolvablePrices');

            return $price;
        });
    }

    /**
     * A scheduled price is removed; a running price stops now, so sales made at it keep
     * the period it applied. The main price only changes through the unit.
     */
    public function delete(ProductPrice $price): void
    {
        DB::transaction(function () use ($price): void {
            $price = ProductPrice::query()->whereKey($price->id)->lockForUpdate()->firstOrFail();
            if ($price->is_main_price) {
                throw ValidationException::withMessages(['price' => 'Harga utama diubah melalui Edit Satuan.']);
            }
            if ($price->status === 'scheduled') {
                $this->cancel($price);

                return;
            }
            if ($price->status !== 'current') {
                throw ValidationException::withMessages(['price' => 'Harga ini sudah tidak berlaku.']);
            }

            $price->update(['ends_at' => now(), 'is_active' => false]);
        });
    }

    private function cancel(ProductPrice $price): void
    {
        DB::transaction(function () use ($price): void {
            $price = ProductPrice::query()->whereKey($price->id)->lockForUpdate()->firstOrFail();
            $previous = ProductPrice::query()
                ->where('product_unit_id', $price->product_unit_id)
                ->when($price->location_id === null, fn ($query) => $query->whereNull('location_id'), fn ($query) => $query->where('location_id', $price->location_id))
                ->where('is_main_price', $price->is_main_price)
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<', $price->starts_at))
                ->lockForUpdate()
                ->get()
                ->sortByDesc(fn (ProductPrice $candidate): int => $candidate->starts_at?->getTimestamp() ?? 0)
                ->first();
            if ($previous && $previous->ends_at?->equalTo($price->starts_at)) {
                $previous->update(['ends_at' => $price->ends_at]);
            }
            $price->update(['is_active' => false]);
            $price->delete();
        });
    }

    /** @return Collection<int, ProductPrice> */
    private function lockedScope(ProductUnit $unit, ?int $locationId, bool $main)
    {
        return ProductPrice::query()
            ->where('product_unit_id', $unit->id)
            ->when($locationId === null, fn ($query) => $query->whereNull('location_id'), fn ($query) => $query->where('location_id', $locationId))
            ->where('is_main_price', $main)
            ->where('is_active', true)
            ->orderBy('starts_at')
            ->lockForUpdate()
            ->get();
    }

    private function assertLocationBelongsToProduct(ProductUnit $unit, ?int $locationId): void
    {
        if ($locationId === null) {
            return;
        }
        $valid = Location::query()
            ->whereKey($locationId)
            ->where('business_id', $unit->product->business_id)
            ->where('is_active', true)
            ->exists();
        if (! $valid) {
            throw ValidationException::withMessages(['location_id' => 'Lokasi tidak aktif atau tidak ditemukan.']);
        }
    }
}
