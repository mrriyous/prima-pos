<?php

namespace App\Models;

use App\Services\Catalog\ProductImageService;
use App\Support\TenantContext;
use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string|null $image_key
 * @property string $sku
 * @property string $unit
 * @property string $cost_price
 * @property string $average_cost_price
 * @property int $stock_quantity
 * @property string $minimum_stock
 * @property int|null $product_category_id
 * @property ProductCategory|null $category
 * @property ProductUnit|null $defaultSaleUnit
 * @property Collection<int, ProductUnit> $units
 * @property Collection<int, InventoryBalance> $inventoryBalances
 * @property InventoryBalance|null $inventoryBalance
 * @property-read string|null $image_url
 * @property-read string|null $image_medium_url
 * @property-read string|null $image_thumb_url
 * @property-read string|null $image_original_url
 */
#[Fillable([
    'business_id', 'product_category_id', 'name', 'image_key', 'sku', 'unit', 'cost_price',
    'average_cost_price', 'stock_quantity', 'minimum_stock', 'is_active',
])]
class Product extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected static function booted(): void
    {
        static::created(function (Product $product): void {
            $locationQuery = InventoryLocation::query()->where('is_active', true);
            if (app(TenantContext::class)->locationId() !== null) {
                $locationQuery->where('location_id', app(TenantContext::class)->locationId());
            }
            $location = $locationQuery->orderByDesc('is_default')->first();
            $quantity = (float) $product->stock_quantity;
            $average = (float) $product->average_cost_price;
            if ($average <= 0 && $quantity > 0) {
                $average = (float) $product->cost_price;
            }
            if ($location) {
                $product->inventoryBalances()->create([
                    'inventory_location_id' => $location->id,
                    'quantity' => $product->stock_quantity,
                    'average_cost' => $average,
                    'stock_value' => $quantity * $average,
                ]);
            }
            if (round((float) $product->average_cost_price, 4) !== round($average, 4)) {
                $product->forceFill(['average_cost_price' => $average])->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'average_cost_price' => 'decimal:4',
            'stock_quantity' => 'integer',
            'minimum_stock' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /** @return HasMany<ProductUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /** @return HasOne<ProductUnit, $this> */
    public function defaultSaleUnit(): HasOne
    {
        return $this->hasOne(ProductUnit::class)->defaultForSale();
    }

    /** @return HasMany<ProductBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $status  "active", "inactive", or null/"all" for every product.
     */
    public function scopeWithStatus(Builder $query, ?string $status): void
    {
        match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function statusFilterOptions(): array
    {
        return [
            ['value' => 'all', 'label' => 'Semua status'],
            ['value' => 'active', 'label' => 'Aktif'],
            ['value' => 'inactive', 'label' => 'Nonaktif'],
        ];
    }

    /**
     * Active products as offered in stock screens, with their on-hand balance and active units.
     *
     * @param  Builder<static>  $query
     */
    public function scopeStockPicker(Builder $query): void
    {
        $query->active()
            ->with(['inventoryBalance', 'units' => fn ($units) => $units->active()->ordered()])
            ->orderBy('name');
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('sku', 'like', $like)
            ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', 'like', $like))
            ->orWhereHas('category', fn (Builder $category) => $category
                ->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $category  Category id, or "none" for uncategorized products.
     */
    public function scopeInCategory(Builder $query, ?string $category): void
    {
        if ($category === null) {
            return;
        }
        $category === 'none'
            ? $query->whereNull('product_category_id')
            : $query->where('product_category_id', (int) $category);
    }

    public function getMainBarcodeAttribute(): ?string
    {
        return $this->defaultSaleUnit?->activeBarcode()?->barcode;
    }

    public function getSalePriceLabelAttribute(): string
    {
        $unit = $this->defaultSaleUnit;
        $price = $unit?->activeRetailPrice();

        return $unit && $price ? CashierShift::formatRupiah($price->amount).' / '.$unit->name : '—';
    }

    public function getWholesalePriceLabelAttribute(): string
    {
        $unit = $this->defaultSaleUnit;
        $price = $unit?->activeRetailPrice();

        return $unit && $price ? CashierShift::formatRupiah($price->amount_wholesale).' / '.$unit->name : '—';
    }

    public function getCategoryLabelAttribute(): string
    {
        return $this->category?->name ?: 'Tanpa kategori';
    }

    /** @return HasMany<InventoryBalance, $this> */
    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    /**
     * Balance at the current location (balances are location-scoped).
     *
     * @return HasOne<InventoryBalance, $this>
     */
    public function inventoryBalance(): HasOne
    {
        return $this->hasOne(InventoryBalance::class);
    }

    /** No balance row means stock has never moved at this location. */
    public function getStockOnHandAttribute(): float
    {
        return (float) ($this->inventoryBalance->quantity ?? 0);
    }

    public function getAverageCostOnHandAttribute(): float
    {
        return (float) ($this->inventoryBalance->average_cost ?? $this->average_cost_price);
    }

    public function getStockLabelAttribute(): string
    {
        return $this->stock_quantity.' '.$this->unit;
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->stock_on_hand <= (float) $this->minimum_stock;
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    public function getImageUrlAttribute(): ?string
    {
        return app(ProductImageService::class)->url($this);
    }

    public function getImageMediumUrlAttribute(): ?string
    {
        return app(ProductImageService::class)->url($this, ProductImageService::MEDIUM);
    }

    public function getImageThumbUrlAttribute(): ?string
    {
        return app(ProductImageService::class)->url($this, ProductImageService::THUMB);
    }

    public function getImageOriginalUrlAttribute(): ?string
    {
        return app(ProductImageService::class)->url($this, ProductImageService::ORIGINAL);
    }
}
