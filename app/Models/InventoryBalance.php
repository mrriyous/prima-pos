<?php

namespace App\Models;

use App\Models\Scopes\LocationScope;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Balances of products that still exist, optionally narrowed by a catalog search.
     *
     * @param  Builder<static>  $query
     */
    public function scopeForProducts(Builder $query, ?string $search = null): void
    {
        $query->whereIn('product_id', Product::query()->search($search)->select('id'));
    }

    /** @param  Builder<static>  $query */
    public function scopeLowStock(Builder $query): void
    {
        $query->whereHas('product', fn (Builder $product) => $product->whereColumn('products.minimum_stock', '>=', 'inventory_balances.quantity'));
    }

    /**
     * Low stock the store should reorder: inactive products are no longer sold.
     *
     * @param  Builder<static>  $query
     */
    public function scopeNeedsRestock(Builder $query): void
    {
        $query->whereHas('product', fn (Builder $product) => $product->where('is_active', true)->whereColumn('products.minimum_stock', '>=', 'inventory_balances.quantity'));
    }

    /** @param  Builder<static>  $query */
    public function scopeOutOfStock(Builder $query): void
    {
        $query->where('quantity', '<=', 0);
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $status  "low", "out", or null/"all" for every balance.
     */
    public function scopeWithStockStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            'low' => $query->lowStock(),
            'out' => $query->outOfStock(),
            default => null,
        };
    }

    /** @param  Builder<static>  $query */
    public function scopeOrderByProductName(Builder $query): void
    {
        $query->orderBy(Product::query()->withTrashed()->select('name')->whereColumn('products.id', 'inventory_balances.product_id'));
    }
}
