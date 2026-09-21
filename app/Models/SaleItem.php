<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['sale_id', 'product_id', 'product_unit_id', 'product_name', 'product_sku', 'barcode', 'unit_name', 'conversion_quantity', 'unit_price', 'quantity', 'base_quantity', 'subtotal', 'gross_subtotal', 'discount_percentage', 'discount_amount', 'manual_discount_amount', 'discount_reason', 'receipt_discount_amount', 'total_discount_amount', 'net_subtotal', 'unit_cost', 'cost_total', 'gross_profit'])]
class SaleItem extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'quantity' => 'decimal:4', 'conversion_quantity' => 'decimal:4', 'base_quantity' => 'decimal:4', 'subtotal' => 'decimal:2', 'gross_subtotal' => 'decimal:2', 'discount_percentage' => 'decimal:4', 'discount_amount' => 'decimal:2', 'manual_discount_amount' => 'decimal:2', 'receipt_discount_amount' => 'decimal:2', 'total_discount_amount' => 'decimal:2', 'net_subtotal' => 'decimal:2', 'unit_cost' => 'decimal:4', 'cost_total' => 'decimal:2', 'gross_profit' => 'decimal:2'];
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
