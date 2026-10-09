<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stock_adjustment_id', 'product_id', 'product_unit_id', 'quantity', 'base_quantity', 'old_stock', 'new_stock'])]
class StockAdjustmentItem extends Model
{
    use AppActivityLog;

    protected function casts(): array
    {
        return ['quantity' => 'float', 'base_quantity' => 'float', 'old_stock' => 'float', 'new_stock' => 'float'];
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
}
