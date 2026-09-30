<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductUnit */
class LabelUnitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $price = $this->activeRetailPrice();

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->product->name,
            'sku' => $this->product->sku,
            'category' => $this->product->category?->name,
            'unit_name' => $this->name,
            'unit_abbreviation' => $this->abbreviation,
            'barcode' => $this->activeBarcode()?->barcode,
            'sale_price' => $price === null ? null : (float) $price->amount,
            'sale_price_formatted' => $price === null ? '—' : CashierShift::formatRupiah($price->amount),
        ];
    }
}
