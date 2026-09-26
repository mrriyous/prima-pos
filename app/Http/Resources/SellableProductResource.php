<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductUnit */
class SellableProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $activePrice = $this->activeRetailPrice();
        $price = (float) $activePrice->amount;
        $balance = $product->inventoryBalances->first();
        $baseStock = $balance === null ? 0.0 : (float) $balance->quantity;
        $unitStock = (int) floor($baseStock / (float) $this->conversion_quantity);
        $barcodes = $this->barcodes->where('is_active', true)->pluck('barcode')->values();

        return ['id' => $product->id, 'product_unit_id' => $this->id, 'name' => $product->name, 'sku' => $product->sku, 'barcode' => $barcodes->first(), 'barcodes' => $barcodes, 'unit' => $this->name, 'unit_abbreviation' => $this->abbreviation, 'conversion_quantity' => (float) $this->conversion_quantity, 'selling_price' => $price, 'price_formatted' => CashierShift::formatRupiah($price), 'stock_quantity' => $unitStock, 'base_stock_quantity' => $baseStock, 'stock_label' => $unitStock.' '.$this->abbreviation, 'is_low_stock' => $baseStock <= (float) $product->minimum_stock, 'category_id' => $product->product_category_id, 'category_name' => $product->category?->name];
    }
}
