<?php

namespace App\Models;

use App\Support\NumberFormat;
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
 * @property-read string $quantity_label
 * @property-read string $base_quantity_label
 * @property-read string|null $old_stock_label
 * @property-read string|null $new_stock_label
 * @property-read string|null $unit_cost_label
 * @property-read float|null $subtotal
 * @property-read string|null $subtotal_label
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
    'allocated_delivery_cost',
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

    public function getAllocatedDeliveryCostLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->allocated_delivery_cost);
    }

    public function getLandedSubtotalLabelAttribute(): ?string
    {
        return $this->subtotal === null ? null : CashierShift::formatRupiah((float) $this->subtotal + (float) $this->allocated_delivery_cost);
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

    public function getQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity($this->quantity).' '.$this->unit->name;
    }

    public function getBaseQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity($this->base_quantity).' '.$this->product->unit;
    }

    public function getOldStockLabelAttribute(): ?string
    {
        return $this->old_stock === null ? null : NumberFormat::quantity($this->old_stock);
    }

    public function getNewStockLabelAttribute(): ?string
    {
        return $this->new_stock === null ? null : NumberFormat::quantity($this->new_stock);
    }

    public function getUnitCostLabelAttribute(): ?string
    {
        return $this->unit_cost === null ? null : CashierShift::formatRupiah($this->unit_cost);
    }

    /** Cost of the line in the purchase unit, as on the supplier invoice. */
    public function getSubtotalAttribute(): ?float
    {
        return $this->unit_cost === null ? null : round((float) $this->quantity * (float) $this->unit_cost, 2);
    }

    public function getSubtotalLabelAttribute(): ?string
    {
        return $this->subtotal === null ? null : CashierShift::formatRupiah($this->subtotal);
    }
}
