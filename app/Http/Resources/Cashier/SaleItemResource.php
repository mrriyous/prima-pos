<?php

namespace App\Http\Resources\Cashier;

use App\Models\SaleItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SaleItem */
class SaleItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $productUnit = $this->productUnit;

        return [
            'id' => $this->id,
            'name' => $this->product_name,
            'unit' => $this->unit_name,
            'unit_abbreviation' => $productUnit?->abbreviation ?? $this->unit_name,
            'sku' => $this->product_sku,
            'barcode' => $this->barcode,
            'is_default_sale_unit' => $productUnit !== null && $productUnit->is_default_sale_unit,
            'quantity' => (float) $this->quantity,
            'returned_quantity' => $this->returned_quantity,
            'returnable_quantity' => $this->returnable_quantity,
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount_amount,
            'discount_percentage' => $this->discount_percentage === null ? null : (float) $this->discount_percentage,
            'unit_price' => (float) $this->unit_price,
            'net_unit_price' => (float) $this->quantity > 0
                ? round((float) $this->net_subtotal / (float) $this->quantity, 4)
                : 0,
            'real_price' => (float) ($this->real_price === null ? $this->unit_price : $this->real_price),
            'is_price_override' => $this->is_price_override,
            'net_subtotal' => (float) $this->net_subtotal,
        ];
    }
}
