<?php

namespace App\Http\Resources;

use App\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductUnit */
class ProductUnitOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'abbreviation' => $this->abbreviation,
            'conversion_quantity' => (float) $this->conversion_quantity,
            'is_base_unit' => $this->is_base_unit,
            'is_default_purchase_unit' => $this->is_default_purchase_unit,
            'is_default_sale_unit' => $this->is_default_sale_unit,
        ];
    }
}
