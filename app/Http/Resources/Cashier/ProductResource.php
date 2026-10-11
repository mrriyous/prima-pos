<?php

namespace App\Http\Resources\Cashier;

use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Services\Catalog\ProductPriceResolver;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

/**
 * A sellable unit as the cashier app caches it. Load with ProductUnit::forCashier().
 *
 * @mixin ProductUnit
 */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $price = $this->activeRetailPrice()
            ?? throw ValidationException::withMessages(['product' => 'Harga jual satuan tidak tersedia.']);
        $product = $this->product;
        $baseStock = (float) $product->inventoryBalances->first()?->quantity;
        $thumbnailUrl = $this->forRequestHost($request, $product->image_thumb_url);
        $mediumUrl = $this->forRequestHost($request, $product->image_medium_url);

        return [
            'product_id' => $product->id,
            'product_unit_id' => $this->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $this->name,
            'unit_abbreviation' => $this->abbreviation,
            'unit_conversion' => (float) $this->conversion_quantity,
            'allows_decimal_quantity' => $this->allows_decimal_quantity,
            'is_default_sale_unit' => $this->is_default_sale_unit,
            'barcode' => $this->barcodeMatching(trim((string) $request->query('query'))) ?? $this->activeBarcode()?->barcode,
            'price' => (float) $price->amount,
            'wholesale_price' => (float) $price->amount_wholesale,
            'prices' => app(ProductPriceResolver::class)
                ->schedule($this->resource, app(TenantContext::class)->locationId())
                ->map(fn (ProductPrice $period): array => [
                    'price' => (float) $period->amount,
                    'wholesale_price' => (float) $period->amount_wholesale,
                    'starts_at' => $period->starts_at?->toIso8601String(),
                    'ends_at' => $period->ends_at?->toIso8601String(),
                ])->all(),
            'stock' => $this->allows_decimal_quantity
                ? round($baseStock / (float) $this->conversion_quantity, ProductUnit::SALE_QUANTITY_DECIMALS)
                : floor($baseStock / (float) $this->conversion_quantity),
            'image_key' => $product->image_key,
            'image_url' => $thumbnailUrl,
            'image_thumb_url' => $thumbnailUrl,
            'image_medium_url' => $mediumUrl,
            'updated_at' => $product->updated_at->max($this->updated_at)->max($price->updated_at)->toIso8601String(),
        ];
    }

    private function forRequestHost(Request $request, ?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== ''
            ? $request->getSchemeAndHttpHost().$path
            : $url;
    }
}
