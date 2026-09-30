<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductFormResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'cost_price' => (float) $this->cost_price,
            'product_category_id' => $this->product_category_id,
            'minimum_stock' => (float) $this->minimum_stock,
            'is_active' => $this->is_active,
            'units' => $this->units->map(fn (ProductUnit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'conversion_quantity' => (float) $unit->conversion_quantity,
                'price' => (float) $unit->activeRetailPrice()?->amount,
                'barcode' => (string) $unit->activeBarcode()?->barcode,
                'is_base_unit' => $unit->is_base_unit,
                'is_default_sale_unit' => $unit->is_default_sale_unit,
                'is_default_purchase_unit' => $unit->is_default_purchase_unit,
            ])->values()->all(),
        ];
    }
}
