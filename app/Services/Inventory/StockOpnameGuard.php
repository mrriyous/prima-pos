<?php

namespace App\Services\Inventory;

use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\StockOpnameLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameGuard
{
    public function assertStockCanChange(Product $product, InventoryLocation $location): void
    {
        $blocked = DB::table('stock_opname_items')
            ->join('stock_opname_locations', 'stock_opname_locations.id', '=', 'stock_opname_items.stock_opname_location_id')
            ->where('stock_opname_locations.inventory_location_id', $location->id)
            ->where('stock_opname_items.product_id', $product->id)
            ->whereIn('stock_opname_locations.status', [
                StockOpnameLocation::STATUS_READY,
                StockOpnameLocation::STATUS_COUNTING,
                StockOpnameLocation::STATUS_PENDING_REVIEW,
            ])
            ->exists();

        if ($blocked) {
            throw ValidationException::withMessages([
                'items' => "Stok {$product->name} sedang dikunci untuk Stock Opname.",
            ]);
        }
    }
}
