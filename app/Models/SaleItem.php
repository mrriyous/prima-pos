<?php

namespace App\Models;

use App\Support\NumberFormat;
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
 * @property int $sale_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $quantity
 * @property string $unit_conversion
 * @property string $quantity_in_base_unit
 * @property string|null $unit_cost
 * @property string|null $costing_method
 * @property string $costing_status
 * @property string|null $merchandise_cost_total
 * @property string|null $delivery_cost_total
 * @property string $net_subtotal
 * @property bool $stock_processed
 * @property Carbon|null $stock_processed_at
 * @property string $product_name
 * @property string|null $product_sku
 * @property string|null $barcode
 * @property string $unit_name
 * @property string $unit_price
 * @property string|null $real_price
 * @property bool $is_price_override
 * @property string $price_type
 * @property-read string $price_type_label
 * @property string $subtotal
 * @property string $discount_amount
 * @property string|null $discount_percentage
 * @property string|null $discount_reason
 * @property string $receipt_discount_amount
 * @property Collection<int, SaleReturnItem> $returnItems
 * @property-read float $returned_quantity
 * @property-read float $returnable_quantity
 * @property-read string $quantity_label
 * @property-read string $returnable_quantity_label
 * @property-read float $line_total
 */
#[Fillable(['sale_id', 'product_id', 'product_unit_id', 'product_price_id', 'price_type', 'product_name', 'product_sku', 'barcode', 'unit_name', 'unit_conversion', 'unit_price', 'real_price', 'is_price_override', 'quantity', 'quantity_in_base_unit', 'subtotal', 'gross_subtotal', 'discount_percentage', 'discount_amount', 'manual_discount_amount', 'discount_reason', 'receipt_discount_amount', 'total_discount_amount', 'net_subtotal', 'unit_cost', 'cost_total', 'gross_profit', 'stock_processed', 'stock_processed_at', 'inventory_costing_policy_id', 'costing_method', 'costing_status', 'costed_at', 'merchandise_cost_total', 'delivery_cost_total'])]
class SaleItem extends Model
{
    use AppActivityLog, SoftDeletes;

    public const PRICE_RETAIL = 'retail';

    public const PRICE_WHOLESALE = 'wholesale';

    public const PRICE_TYPES = [self::PRICE_RETAIL, self::PRICE_WHOLESALE];

    /** Whole quantities stay integers, so receipts queued before decimal sales keep their sync fingerprint. */
    public static function normalizeQuantity(float|int|string $quantity): int|float
    {
        $rounded = round((float) $quantity, ProductUnit::SALE_QUANTITY_DECIMALS);

        return floor($rounded) === $rounded ? (int) $rounded : $rounded;
    }

    /**
     * A weighed line is rounded half up to whole rupiah; whole quantities keep the exact price times quantity.
     * The weighed path uses integer cents and thousandths so the cashier app reproduces it bit for bit.
     */
    public static function grossFor(float $unitPrice, float|int|string $quantity): float
    {
        $quantity = self::normalizeQuantity($quantity);
        if (is_int($quantity)) {
            return round($unitPrice * $quantity, 2);
        }

        $cents = (int) round($unitPrice * 100);
        $thousandths = (int) round($quantity * 1000);

        return (float) intdiv($cents * $thousandths + 50_000, 100_000);
    }

    /** @return array{unit_cost: float, cost_total: float, gross_profit: float} */
    public static function costSnapshot(float $baseQuantity, float $baseUnitCost, float $netSubtotal): array
    {
        $costTotal = round($baseQuantity * $baseUnitCost, 2);

        return ['unit_cost' => $baseUnitCost, 'cost_total' => $costTotal, 'gross_profit' => round($netSubtotal - $costTotal, 2)];
    }

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'real_price' => 'decimal:2', 'is_price_override' => 'boolean', 'quantity' => 'decimal:4', 'unit_conversion' => 'decimal:4', 'quantity_in_base_unit' => 'decimal:4', 'subtotal' => 'decimal:2', 'gross_subtotal' => 'decimal:2', 'discount_percentage' => 'decimal:4', 'discount_amount' => 'decimal:2', 'manual_discount_amount' => 'decimal:2', 'receipt_discount_amount' => 'decimal:2', 'total_discount_amount' => 'decimal:2', 'net_subtotal' => 'decimal:2', 'unit_cost' => 'decimal:4', 'cost_total' => 'decimal:2', 'gross_profit' => 'decimal:2', 'stock_processed' => 'boolean', 'stock_processed_at' => 'datetime'];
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

    /** @return BelongsTo<ProductUnit, $this> */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class)->withTrashed();
    }

    /** @return BelongsTo<ProductPrice, $this> */
    public function productPrice(): BelongsTo
    {
        return $this->belongsTo(ProductPrice::class)->withTrashed();
    }

    /** @return HasMany<SaleReturnItem, $this> */
    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function getReturnedQuantityAttribute(): float
    {
        return (float) $this->returnItems->sum('quantity');
    }

    public function getReturnableQuantityAttribute(): float
    {
        return round((float) $this->quantity - $this->returned_quantity, 4);
    }

    public function getQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity($this->quantity);
    }

    public function getReturnableQuantityLabelAttribute(): string
    {
        return NumberFormat::quantity($this->returnable_quantity);
    }

    /** Line total after the item discount, before the share of the receipt discount. */
    public function getLineTotalAttribute(): float
    {
        return (float) $this->subtotal - (float) $this->discount_amount;
    }

    public function getPriceTypeLabelAttribute(): string
    {
        return $this->price_type === self::PRICE_WHOLESALE ? 'Grosir' : 'Eceran';
    }

    /** The percentage the cashier entered; null for a nominal or no discount. */
    public function getDiscountPercentageLabelAttribute(): ?string
    {
        return $this->discount_percentage === null ? null : Sale::formatPercentage($this->discount_percentage);
    }

    /** The item discount as a share of the subtotal, however it was entered. */
    public function getEffectiveDiscountPercentageLabelAttribute(): ?string
    {
        if ((float) $this->discount_amount <= 0 || (float) $this->subtotal <= 0) {
            return null;
        }

        return $this->discount_percentage_label
            ?? Sale::formatPercentage((float) $this->discount_amount / (float) $this->subtotal * 100);
    }
}
