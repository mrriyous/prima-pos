<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $stock_receiving_id
 * @property int $product_id
 * @property int $unit_id
 * @property float $quantity
 * @property float $base_quantity
 * @property float|null $old_stock
 * @property float|null $new_stock
 * @property float|null $unit_cost
 * @property string|null $notes
 * @property Product $product
 * @property ProductUnit $unit
 * @property-read Collection<int, ProductUnit> $unit_options
 */
#[Fillable([
    'stock_receiving_id',
    'product_id',
    'unit_id',
    'quantity',
    'base_quantity',
    'old_stock',
    'new_stock',
    'unit_cost',
    'notes',
])]
class StockReceivingItem extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'old_stock' => 'decimal:4',
            'new_stock' => 'decimal:4',
            'unit_cost' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<StockReceiving, $this> */
    public function stockReceiving(): BelongsTo
    {
        return $this->belongsTo(StockReceiving::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id')->withTrashed();
    }

    /** @return Collection<int, ProductUnit> */
    public function getUnitOptionsAttribute(): Collection
    {
        return $this->product->units->where('is_active', true)->values();
    }
}
