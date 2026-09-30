<?php

namespace App\Http\Resources\Cashier;

use App\Models\ProductUnit;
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

        return [
            'product_id' => $product->id,
            'product_unit_id' => $this->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $this->name,
            'unit_abbreviation' => $this->abbreviation,
            'unit_conversion' => (float) $this->conversion_quantity,
            'barcode' => $this->barcodeMatching(trim((string) $request->query('query'))) ?? $this->activeBarcode()?->barcode,
            'price' => (float) $price->amount,
            'stock' => floor($baseStock / (float) $this->conversion_quantity),
            'updated_at' => $product->updated_at->max($this->updated_at)->toIso8601String(),
        ];
    }
}
