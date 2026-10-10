<?php

namespace App\Models;

use App\Support\NumberFormat;
use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property float $quantity
 * @property float|null $target_quantity Counted stock in the line's unit; a draft line has either this or a change in quantity.
 * @property float $base_quantity
 * @property float|null $old_stock
 * @property float|null $new_stock
 * @property Product $product
 * @property ProductUnit $unit
 * @property-read string $quantity_label
 * @property-read string $base_quantity_label
 * @property-read string|null $old_stock_label
 * @property-read string|null $new_stock_label
 */
#[Fillable(['stock_adjustment_id', 'product_id', 'product_unit_id', 'quantity', 'target_quantity', 'base_quantity', 'old_stock', 'new_stock'])]
class StockAdjustmentItem extends Model
{
    use AppActivityLog;

    protected function casts(): array
    {
        return ['quantity' => 'float', 'target_quantity' => 'float', 'base_quantity' => 'float', 'old_stock' => 'float', 'new_stock' => 'float'];
    }

    /** @return BelongsTo<StockAdjustment, $this> */
    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class, 'stock_adjustment_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id')->withTrashed();
    }

    /** Unsigned; the page shows the direction with color and an arrow. */
    public function getQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity(abs($this->quantity)).' '.$this->unit->name;
    }

    public function getBaseQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity(abs($this->base_quantity)).' '.$this->product->unit;
    }

    public function getOldStockLabelAttribute(): ?string
    {
        return $this->old_stock === null ? null : NumberFormat::quantity($this->old_stock);
    }

    public function getNewStockLabelAttribute(): ?string
    {
        return $this->new_stock === null ? null : NumberFormat::quantity($this->new_stock);
    }
}
