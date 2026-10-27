<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $sale_return_id
 * @property int $sale_item_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $quantity
 * @property string $base_quantity
 * @property string $disposition
 * @property string $refund_amount
 * @property string $unit_cost
 * @property string $cost_total
 * @property SaleItem $saleItem
 */
#[Fillable([
    'sale_return_id', 'sale_item_id', 'invoice_number', 'return_number', 'product_id', 'product_name',
    'product_sku', 'barcode', 'product_unit_id', 'unit_name', 'quantity', 'unit_refund_amount',
    'base_quantity', 'disposition', 'reason', 'notes', 'refund_amount', 'unit_cost',
    'original_unit_cost', 'cost_total',
    'costing_method', 'inventory_costing_policy_id', 'merchandise_cost_total', 'delivery_cost_total',
])]
class SaleReturnItem extends Model
{
    use AppActivityLog, SoftDeletes;

    public const DISPOSITION_SELLABLE = 'sellable';

    public const DISPOSITION_DAMAGED = 'damaged';

    public const DISPOSITION_EXPIRED = 'expired';

    public const DISPOSITION_NOT_RECEIVED = 'not_received';

    /** @return list<array{value: string, label: string}> */
    public static function dispositionOptions(): array
    {
        return [
            ['value' => self::DISPOSITION_SELLABLE, 'label' => 'Layak dijual'],
            ['value' => self::DISPOSITION_DAMAGED, 'label' => 'Rusak'],
            ['value' => self::DISPOSITION_EXPIRED, 'label' => 'Kedaluwarsa'],
            ['value' => self::DISPOSITION_NOT_RECEIVED, 'label' => 'Tidak diterima'],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function reasonOptions(): array
    {
        return [
            ['value' => 'damaged', 'label' => 'Rusak'],
            ['value' => 'expired', 'label' => 'Kedaluwarsa'],
            ['value' => 'wrong_item', 'label' => 'Salah barang'],
            ['value' => 'customer_request', 'label' => 'Permintaan pelanggan'],
            ['value' => 'other', 'label' => 'Lainnya'],
        ];
    }

    public function getDispositionLabelAttribute(): string
    {
        foreach (self::dispositionOptions() as $option) {
            if ($option['value'] === $this->disposition) {
                return $option['label'];
            }
        }

        return $this->disposition;
    }

    public function getReasonLabelAttribute(): string
    {
        foreach (self::reasonOptions() as $option) {
            if ($option['value'] === $this->reason) {
                return $option['label'];
            }
        }

        return $this->reason;
    }

    public function getSummaryAttribute(): string
    {
        $unit = trim((string) ($this->saleItem->unit_name ?? ''));

        return ((float) $this->quantity).' '.($unit !== '' ? $unit : 'pcs').' '.$this->saleItem->product_name.' · '.$this->disposition_label;
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'unit_refund_amount' => 'decimal:4', 'base_quantity' => 'decimal:4',
            'refund_amount' => 'decimal:2', 'unit_cost' => 'decimal:4',
            'original_unit_cost' => 'decimal:4', 'cost_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<SaleReturn, $this> */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    /** @return BelongsTo<SaleItem, $this> */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}
