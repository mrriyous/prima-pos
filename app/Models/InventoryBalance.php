<?php

namespace App\Models;

use App\Models\Scopes\LocationScope;
use App\Support\NumberFormat;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @property int $id
 * @property int $business_id
 * @property int $product_id
 * @property Product $product
 * @property InventoryLocation $location
 * @property string $quantity
 * @property string $average_cost
 * @property string $stock_value
 * @property string $merchandise_value
 * @property string $delivery_value
 * @property bool $cost_layers_initialized
 * @property-read string $stock_status
 * @property-read string $stock_status_label
 * @property-read string $quantity_label
 * @property-read string $minimum_stock_label
 * @property-read string $average_cost_label
 * @property-read string $stock_value_label
 */
#[Fillable(['business_id', 'location_id', 'product_id', 'inventory_location_id', 'quantity', 'average_cost', 'stock_value', 'merchandise_value', 'delivery_value', 'cost_layers_initialized'])]
class InventoryBalance extends Model
{
    use BelongsToBusiness;

    /** Stock that has not sold for this many days counts as idle (dead stock). */
    public const IDLE_DAYS = 30;

    /** @var array<string, string> */
    public const STATUSES = [
        'all' => 'Semua Produk',
        'low' => 'Stok Menipis',
        'out' => 'Stok Habis',
        'idle' => 'Tanpa Pergerakan',
    ];

    /** @var list<string> */
    public const SORTS = ['product', 'quantity', 'stock_value'];

    /** @var list<int> */
    public const PER_PAGE_OPTIONS = [15, 25, 50, 100];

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
     * Balances of products that still exist, optionally narrowed by a catalog search and category.
     *
     * @param  Builder<static>  $query
     * @param  string|null  $category  Category id, or "none" for uncategorized products.
     */
    public function scopeForProducts(Builder $query, ?string $search = null, ?string $category = null): void
    {
        $query->whereIn('product_id', Product::query()->search($search)->inCategory($category)->select('id'));
    }

    /**
     * Active products still in stock but at or below their minimum.
     *
     * @param  Builder<static>  $query
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->where('quantity', '>', 0)->needsRestock();
    }

    /**
     * Low or empty stock the store should reorder: inactive products are no longer sold.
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
        $query->where('quantity', '<=', 0)->whereHas('product', fn (Builder $product) => $product->where('is_active', true));
    }

    /**
     * Stock on hand that has not sold at this location for {@see self::IDLE_DAYS} days.
     * Balances opened within that window are excluded so new arrivals are not flagged.
     *
     * @param  Builder<static>  $query
     */
    public function scopeIdle(Builder $query): void
    {
        $since = now()->subDays(self::IDLE_DAYS);

        $query->where('quantity', '>', 0)
            ->where('inventory_balances.created_at', '<', $since)
            ->whereNotExists(fn (QueryBuilder $sales) => $sales->selectRaw('1')
                ->from('inventory_transaction_lines')
                ->join('inventory_transactions', 'inventory_transactions.id', '=', 'inventory_transaction_lines.inventory_transaction_id')
                ->whereColumn('inventory_transaction_lines.product_id', 'inventory_balances.product_id')
                ->whereColumn('inventory_transactions.source_location_id', 'inventory_balances.inventory_location_id')
                ->where('inventory_transactions.type', 'sale')
                ->whereNull('inventory_transactions.deleted_at')
                ->where('inventory_transactions.occurred_at', '>=', $since));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $status  A {@see self::STATUSES} key; "all" or null keeps every balance.
     */
    public function scopeWithStockStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            'low' => $query->lowStock(),
            'out' => $query->outOfStock(),
            'idle' => $query->idle(),
            default => null,
        };
    }

    /**
     * @param  Builder<static>  $query
     * @param  string  $sort  A {@see self::SORTS} value; anything else sorts by product name.
     */
    public function scopeSortBy(Builder $query, string $sort, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'quantity' => $query->orderBy('quantity', $direction),
            'stock_value' => $query->orderBy('stock_value', $direction),
            default => $query->orderBy(Product::query()->withTrashed()->select('name')->whereColumn('products.id', 'inventory_balances.product_id'), $direction),
        };
        $query->orderBy('inventory_balances.id');
    }

    /**
     * The stock table as filtered on the inventory page and its export.
     *
     * @param  Builder<static>  $query
     * @param  array{search: string|null, category: string|null, status: string, sort: string, direction: string}  $filters
     */
    public function scopeListed(Builder $query, array $filters): void
    {
        $query->with(['location', 'product.category'])
            ->forProducts($filters['search'], $filters['category'])
            ->withStockStatus($filters['status'])
            ->sortBy($filters['sort'], $filters['direction']);
    }

    /** "inactive", "out", "low", or "ok"; inactive products are never flagged for restock. */
    public function getStockStatusAttribute(): string
    {
        $quantity = (float) $this->quantity;

        return match (true) {
            ! $this->product->is_active => 'inactive',
            $quantity <= 0 => 'out',
            $quantity <= (float) $this->product->minimum_stock => 'low',
            default => 'ok',
        };
    }

    public function getStockStatusLabelAttribute(): string
    {
        return match ($this->stock_status) {
            'inactive' => 'Nonaktif',
            'out' => 'Habis',
            'low' => 'Menipis',
            default => 'Aman',
        };
    }

    public function getQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity($this->quantity).' '.$this->product->unit;
    }

    public function getMinimumStockLabelAttribute(): string
    {
        return 'Min. '.NumberFormat::quantity($this->product->minimum_stock).' '.$this->product->unit;
    }

    public function getAverageCostLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->average_cost);
    }

    public function getStockValueLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->stock_value);
    }
}
