<?php

namespace App\Models;

use App\Support\NumberFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Product $product
 * @property ProductUnit|null $productUnit
 * @property string $quantity
 * @property string $base_quantity
 * @property string $unit_cost
 * @property string $total_cost
 * @property string $balance_quantity_after
 * @property string $average_cost_after
 * @property string $costing_method
 * @property int $inventory_costing_policy_id
 * @property string $merchandise_cost_total
 * @property string $delivery_cost_total
 * @property-read string $unit_name
 * @property-read string $quantity_label
 * @property-read string $balance_quantity_after_label
 * @property-read string $total_cost_label
 */
#[Fillable(['inventory_transaction_id', 'product_id', 'product_unit_id', 'quantity', 'base_quantity', 'unit_cost', 'total_cost', 'balance_quantity_after', 'average_cost_after', 'inventory_costing_policy_id', 'costing_method', 'merchandise_cost_total', 'delivery_cost_total'])]
class InventoryTransactionLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'base_quantity' => 'decimal:4', 'unit_cost' => 'decimal:4', 'total_cost' => 'decimal:2', 'balance_quantity_after' => 'decimal:4', 'average_cost_after' => 'decimal:4'];
    }

    /** @return BelongsTo<InventoryTransaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductUnit, $this> */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class)->withTrashed();
    }

    /** Lines recorded without a unit (such as stock counts) are in the base unit. */
    public function getUnitNameAttribute(): string
    {
        return $this->productUnit ? $this->productUnit->name : $this->product->unit;
    }

    /** Unsigned; the list shows the direction with color and an arrow. */
    public function getQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity(abs((float) $this->quantity)).' '.$this->unit_name;
    }

    public function getBalanceQuantityAfterLabelAttribute(): string
    {
        return NumberFormat::quantity($this->balance_quantity_after).' '.$this->product->unit;
    }

    /** Unsigned; the list shows the direction with color and an arrow. */
    public function getTotalCostLabelAttribute(): string
    {
        return CashierShift::formatRupiah(abs((float) $this->total_cost));
    }
}
