<?php

namespace App\Http\Resources;

use App\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A unit row on the product edit page. Load with product, prices, and barcodes.
 *
 * @mixin ProductUnit
 */
class ProductUnitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'abbreviation' => $this->abbreviation,
            'option_label' => $this->option_label,
            'conversion_quantity' => (float) $this->conversion_quantity,
            'conversion_label' => $this->conversion_label,
            'price' => (float) $this->activeRetailPrice()?->amount,
            'price_label' => $this->price_label,
            'is_base_unit' => $this->is_base_unit,
            'is_default_sale_unit' => $this->is_default_sale_unit,
            'is_default_purchase_unit' => $this->is_default_purchase_unit,
            'conversion_locked' => ! $this->is_base_unit && $this->isUsed(),
            'barcode_count' => $this->barcodes->count(),
        ];
    }
}
