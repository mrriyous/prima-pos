<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Product $product
 * @property string $name
 * @property string $abbreviation
 * @property string $conversion_quantity
 * @property bool $is_base_unit
 * @property Collection<int, ProductBarcode> $barcodes
 * @property Collection<int, ProductPrice> $prices
 */
#[Fillable(['product_id', 'name', 'abbreviation', 'conversion_quantity', 'is_base_unit', 'is_default_sale_unit', 'is_default_purchase_unit', 'is_active'])]
class ProductUnit extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return ['conversion_quantity' => 'decimal:4', 'is_base_unit' => 'boolean', 'is_default_sale_unit' => 'boolean', 'is_default_purchase_unit' => 'boolean', 'is_active' => 'boolean'];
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

    public function activeRetailPrice(): ?ProductPrice
    {
        if ($this->relationLoaded('prices')) {
            return $this->prices
                ->filter(fn (ProductPrice $price): bool => $this->retailPriceIsCurrent($price))
                ->sortByDesc(fn (ProductPrice $price): int => $price->starts_at instanceof Carbon ? $price->starts_at->getTimestamp() : PHP_INT_MIN)
                ->first();
        }

        return $this->prices()
            ->where('price_type', 'retail')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->latest('starts_at')
            ->first();
    }

    private function retailPriceIsCurrent(ProductPrice $price): bool
    {
        if ($price->price_type !== 'retail' || ! $price->is_active) {
            return false;
        }
        if ($price->starts_at instanceof Carbon && $price->starts_at->isFuture()) {
            return false;
        }
        if ($price->ends_at instanceof Carbon && $price->ends_at->isPast()) {
            return false;
        }

        return true;
    }

    public function activeBarcode(): ?ProductBarcode
    {
        $active = $this->barcodes->where('is_active', true);

        return $active->firstWhere('is_primary', true) ?? $active->first();
    }
}
