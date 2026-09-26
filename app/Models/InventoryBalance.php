<?php

namespace App\Models;

use App\Models\Scopes\LocationScope;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property int $product_id @property Product $product @property InventoryLocation $location @property string $quantity @property string $average_cost @property string $stock_value */
#[Fillable(['business_id', 'location_id', 'product_id', 'inventory_location_id', 'quantity', 'average_cost', 'stock_value'])]
class InventoryBalance extends Model
{
    use BelongsToBusiness;

    protected static function booted(): void
    {
        static::addGlobalScope(new LocationScope);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'average_cost' => 'decimal:4', 'stock_value' => 'decimal:2'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<InventoryLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }
}
