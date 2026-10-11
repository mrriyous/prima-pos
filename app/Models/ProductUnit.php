<?php

namespace App\Models;

use App\Services\Catalog\ProductPriceResolver;
use App\Support\NumberFormat;
use App\Support\TenantContext;
use App\Traits\AppActivityLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property Product $product
 * @property string $name
 * @property string $abbreviation
 * @property string $conversion_quantity
 * @property bool $allows_decimal_quantity
 * @property bool $is_base_unit
 * @property bool $is_default_sale_unit
 * @property bool $is_default_purchase_unit
 * @property bool $is_active
 * @property Collection<int, ProductBarcode> $barcodes
 * @property Collection<int, ProductPrice> $prices
 * @property Collection<int, ProductPrice> $resolvablePrices
 * @property-read string $conversion_label
 * @property-read string $option_label
 * @property-read string $price_label
 * @property-read string $type_label
 */
#[Fillable(['product_id', 'name', 'abbreviation', 'conversion_quantity', 'allows_decimal_quantity', 'is_base_unit', 'is_default_sale_unit', 'is_default_purchase_unit', 'is_active'])]
class ProductUnit extends Model
{
    use AppActivityLog, SoftDeletes;

    /** Decimal units are weighed, so a sale line stops at grams for a Kg unit. */
    public const SALE_QUANTITY_DECIMALS = 3;

    protected function casts(): array
    {
        return ['conversion_quantity' => 'decimal:4', 'allows_decimal_quantity' => 'boolean', 'is_base_unit' => 'boolean', 'is_default_sale_unit' => 'boolean', 'is_default_purchase_unit' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<ProductBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /** @return HasMany<ProductPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Active prices that can resolve now or become effective later.
     * Ended, inactive, and soft-deleted rows remain stored as history but are
     * not loaded by normal catalog and cashier flows.
     *
     * @return HasMany<ProductPrice, $this>
     */
    public function resolvablePrices(): HasMany
    {
        return $this->hasMany(ProductPrice::class)
            ->where('is_active', true)
            ->where(fn (Builder $period) => $period
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', now()));
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * An active unit of an active product.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->active()->whereRelation('product', 'is_active', true);
    }

    /** @param  Builder<static>  $query */
    public function scopeDefaultForSale(Builder $query): void
    {
        $query->where('is_default_sale_unit', true);
    }

    /**
     * Active units of active products that have an active price.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSellable(Builder $query): void
    {
        $locationId = app(TenantContext::class)->locationId();
        $now = now();

        $query->available()
            ->whereHas('prices', fn (Builder $prices) => $prices
                ->whereNull('product_prices.deleted_at')
                ->where('is_active', true)
                ->where(fn (Builder $period) => $period->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                ->when($locationId === null, fn (Builder $scope) => $scope->whereNull('location_id'), fn (Builder $scope) => $scope->where(fn (Builder $available) => $available->whereNull('location_id')->orWhere('location_id', $locationId))));
    }

    /**
     * Units the cashier app can sell, with the stock of the store's own inventory location.
     *
     * @param  Builder<static>  $query
     */
    public function scopeForCashier(Builder $query): void
    {
        $inventoryLocationId = InventoryLocation::defaultIdFor(app(TenantContext::class)->locationId());

        $query->sellable()
            ->with([
                'product.inventoryBalances' => fn ($balances) => $balances->where('inventory_location_id', $inventoryLocationId),
                'barcodes',
                'resolvablePrices',
            ]);
    }

    /**
     * An active barcode or the product SKU equal to the scanned code.
     *
     * @param  Builder<static>  $query
     */
    public function scopeMatchingCode(Builder $query, string $code): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->whereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', $code)->where('is_active', true))
            ->orWhereHas('product', fn (Builder $product) => $product->where('sku', $code)));
    }

    /**
     * Barcode and SKU contain the whole query; the name must contain every word
     * in any order, so "beras premium" finds "Beras Ramos Premium".
     *
     * @param  Builder<static>  $query
     */
    public function scopeMatchingText(Builder $query, string $text): void
    {
        $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $query->where(fn (Builder $inner) => $inner
            ->whereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', 'like', '%'.$text.'%')->where('is_active', true))
            ->orWhereHas('product', fn (Builder $product) => $product
                ->where('sku', 'like', '%'.$text.'%')
                ->orWhere(function (Builder $name) use ($words): void {
                    foreach ($words as $word) {
                        $name->where('name', 'like', '%'.$word.'%');
                    }
                })));
    }

    /** The active barcode containing what the cashier typed, so the app shows the code they scanned. */
    public function barcodeMatching(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        return $this->barcodes->first(fn (ProductBarcode $barcode): bool => $barcode->is_active && str_contains($barcode->barcode, $text))?->barcode;
    }

    /**
     * Base unit first, then from the smallest to the largest pack.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByDesc('is_base_unit')->orderBy('conversion_quantity')->orderBy('name');
    }

    /**
     * Products by name, each with its main selling unit first, so a name or SKU
     * lookup picks the unit the store usually sells. The cashier app's offline
     * search uses the same order.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSaleOrdered(Builder $query): void
    {
        $query->orderBy(Product::query()->select('name')->whereColumn('products.id', 'product_units.product_id'))
            ->orderByDesc('is_default_sale_unit')
            ->ordered();
    }

    /**
     * Units as listed on the product edit page, each with its barcodes.
     *
     * @param  Builder<static>  $query
     */
    public function scopeForProductForm(Builder $query): void
    {
        $query->ordered()->with([
            'product',
            'resolvablePrices.location',
            'resolvablePrices.creator',
            'barcodes' => fn ($barcodes) => $barcodes->ordered()->with('unit'),
        ]);
    }

    /** @param  Builder<static>  $query */
    public function scopeOrderByProductName(Builder $query): void
    {
        $query->orderBy(Product::query()->select('name')->whereColumn('products.id', 'product_units.product_id'))
            ->orderBy('name');
    }

    /**
     * Matches the unit itself, its own barcodes, or its product's name and SKU.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('abbreviation', 'like', $like)
            ->orWhereIn('product_id', Product::query()
                ->where(fn (Builder $product) => $product->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                ->select('id'))
            ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', 'like', $like)));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $category  Category id; null or "all" leaves the query unfiltered.
     */
    public function scopeInCategory(Builder $query, ?string $category): void
    {
        if ($category === null || $category === 'all') {
            return;
        }

        $query->whereIn('product_id', Product::query()->inCategory($category)->select('id'));
    }

    /**
     * @param  Builder<static>  $query
     * @param  list<int>  $productIds
     */
    public function scopeOfProducts(Builder $query, array $productIds): void
    {
        if ($productIds !== []) {
            $query->whereIn('product_id', $productIds);
        }
    }

    public function activeRetailPrice(): ?ProductPrice
    {
        return app(ProductPriceResolver::class)->resolve($this, app(TenantContext::class)->locationId());
    }

    public function standardRetailPrice(?CarbonInterface $at = null): ?ProductPrice
    {
        return app(ProductPriceResolver::class)->standard($this, $at);
    }

    /** The open-ended all-location price, changed only by editing the unit. */
    public function mainRetailPrice(?CarbonInterface $at = null): ?ProductPrice
    {
        return app(ProductPriceResolver::class)->main($this, $at);
    }

    public function retailPriceForLocation(int $locationId, ?CarbonInterface $at = null): ?ProductPrice
    {
        return app(ProductPriceResolver::class)->resolve($this, $locationId, $at);
    }

    public function activeBarcode(): ?ProductBarcode
    {
        return $this->barcodes->first(fn (ProductBarcode $barcode): bool => $barcode->is_active && $barcode->is_primary);
    }

    /** Sales, receivings, returns, and stock movements keep reading this unit's conversion. */
    public function isUsed(): bool
    {
        return SaleItem::query()->where('product_unit_id', $this->id)->exists()
            || StockReceivingItem::query()->where('unit_id', $this->id)->exists()
            || SaleReturnItem::query()->where('product_unit_id', $this->id)->exists()
            || InventoryTransactionLine::query()->where('product_unit_id', $this->id)->exists();
    }

    public function getConversionLabelAttribute(): string
    {
        return NumberFormat::quantity($this->conversion_quantity).' '.$this->product->unit;
    }

    public function getOptionLabelAttribute(): string
    {
        return "{$this->name} ({$this->abbreviation})";
    }

    public function getPriceLabelAttribute(): string
    {
        $price = $this->activeRetailPrice();

        return $price ? CashierShift::formatRupiah($price->amount) : '—';
    }

    public function getTypeLabelAttribute(): string
    {
        $types = [];
        if ($this->is_base_unit) {
            $types[] = 'Satuan Dasar';
        }
        if ($this->is_default_sale_unit) {
            $types[] = 'Penjualan Utama';
        }
        if ($this->is_default_purchase_unit) {
            $types[] = 'Pembelian Utama';
        }

        return $types === [] ? 'Satuan Tambahan' : implode(' / ', $types);
    }
}
