<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\Location;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A unit row on the product edit page. Load with product, prices, and barcodes.
 *
 * @mixin ProductUnit
 */
class ProductUnitResource extends JsonResource
{
    /** @var Collection<int, Location>|null */
    private ?Collection $locations = null;

    /** @param Collection<int, Location> $locations */
    public function usingLocations(Collection $locations): self
    {
        $this->locations = $locations;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $main = $this->mainRetailPrice();
        $locations = $this->locations
            ?? $request->user()?->accessibleLocations()
            ?? Location::query()->active()->orderBy('name')->get();
        $locationIds = $locations->modelKeys();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'abbreviation' => $this->abbreviation,
            'option_label' => $this->option_label,
            'conversion_quantity' => (float) $this->conversion_quantity,
            'conversion_label' => $this->conversion_label,
            'allows_decimal_quantity' => $this->allows_decimal_quantity,
            'type_label' => $this->type_label,
            'main_price_id' => $main?->id,
            'price' => (float) $main?->amount,
            'price_label' => $main->amount_label ?? '—',
            'price_wholesale' => (float) $main?->amount_wholesale,
            'price_wholesale_label' => $main->amount_wholesale_label ?? '—',
            'price_updated_date' => $main?->updated_date,
            'price_updated_time' => $main?->updated_time,
            'location_prices' => $locations->map(function (Location $location): array {
                $price = $this->retailPriceForLocation($location->id);
                $override = $price?->location_id === $location->id;

                return [
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'location_code' => $location->code,
                    'amount' => $price === null ? null : (float) $price->amount,
                    'amount_label' => $price === null ? '—' : CashierShift::formatRupiah($price->amount),
                    'source' => $override ? 'location' : 'standard',
                    'source_label' => $override ? 'Harga khusus' : 'Harga standar',
                ];
            })->values(),
            'price_history' => ProductPriceResource::collection(
                $this->resolvablePrices
                    ->filter(fn (ProductPrice $price): bool => $price->location_id === null || in_array($price->location_id, $locationIds, true))
                    ->sortByDesc(fn (ProductPrice $price): int => $price->starts_at?->getTimestamp() ?? 0)
                    ->values(),
            )->resolve($request),
            'is_base_unit' => $this->is_base_unit,
            'is_default_sale_unit' => $this->is_default_sale_unit,
            'is_default_purchase_unit' => $this->is_default_purchase_unit,
            'conversion_locked' => ! $this->is_base_unit && $this->isUsed(),
            'barcode_count' => $this->barcodes->count(),
        ];
    }
}
