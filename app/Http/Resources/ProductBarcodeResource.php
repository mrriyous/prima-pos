<?php

namespace App\Http\Resources;

use App\Models\ProductBarcode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A barcode row on the product edit page. Load with unit.
 *
 * @mixin ProductBarcode
 */
class ProductBarcodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'label' => $this->label,
            'is_primary' => $this->is_primary,
            'product_unit_id' => $this->product_unit_id,
            'unit_name' => $this->unit->name,
            'unit_abbreviation' => $this->unit->abbreviation,
        ];
    }
}
