<?php

namespace App\Http\Resources\Cashier;

use App\Models\ProductBarcode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One scannable code of a sellable unit, as the cashier app caches it for offline lookup.
 *
 * @mixin ProductBarcode
 */
class ProductBarcodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'barcode' => $this->barcode,
            'product_unit_id' => $this->product_unit_id,
        ];
    }
}
