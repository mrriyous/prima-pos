<?php

namespace App\Http\Resources;

use App\Models\InventoryBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryBalance */
class InventoryBalanceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $product = $this->product->setRelation('inventoryBalance', $this->resource);

        return [
            'id' => $this->id,
            'product_id' => $product->id,
            'product' => $product->name,
            'sku' => $product->sku,
            'category' => $product->category_label,
            'category_code' => $product->category?->code,
            'quantity_label' => $this->quantity_label,
            'minimum_stock_label' => $this->minimum_stock_label,
            'stock_status' => $this->stock_status,
            'stock_status_label' => $this->stock_status_label,
            'average_cost_label' => $this->average_cost_label,
            'stock_value_label' => $this->stock_value_label,
            'movements_url' => route('inventory.movements', ['search' => $product->sku], false),
            'product_option' => InventoryProductResource::make($product)->resolve($request),
        ];
    }
}
