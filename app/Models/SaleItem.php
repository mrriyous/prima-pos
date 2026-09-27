<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $quantity
 * @property string $unit_conversion
 * @property string $quantity_in_base_unit
 * @property string $unit_cost
 * @property string $net_subtotal
 * @property bool $stock_processed
 * @property Carbon|null $stock_processed_at
 */
#[Fillable(['sale_id', 'product_id', 'product_unit_id', 'product_name', 'product_sku', 'barcode', 'unit_name', 'unit_conversion', 'unit_price', 'quantity', 'quantity_in_base_unit', 'subtotal', 'gross_subtotal', 'discount_percentage', 'discount_amount', 'manual_discount_amount', 'discount_reason', 'receipt_discount_amount', 'total_discount_amount', 'net_subtotal', 'unit_cost', 'cost_total', 'gross_profit', 'stock_processed', 'stock_processed_at'])]
class SaleItem extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'quantity' => 'decimal:4', 'unit_conversion' => 'decimal:4', 'quantity_in_base_unit' => 'decimal:4', 'subtotal' => 'decimal:2', 'gross_subtotal' => 'decimal:2', 'discount_percentage' => 'decimal:4', 'discount_amount' => 'decimal:2', 'manual_discount_amount' => 'decimal:2', 'receipt_discount_amount' => 'decimal:2', 'total_discount_amount' => 'decimal:2', 'net_subtotal' => 'decimal:2', 'unit_cost' => 'decimal:4', 'cost_total' => 'decimal:2', 'gross_profit' => 'decimal:2', 'stock_processed' => 'boolean', 'stock_processed_at' => 'datetime'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<SaleReturnItem, $this> */
    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }
}
