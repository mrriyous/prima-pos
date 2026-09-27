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
#[Fillable(['sale_return_id', 'sale_item_id', 'product_id', 'product_unit_id', 'quantity', 'base_quantity', 'disposition', 'refund_amount', 'unit_cost', 'cost_total'])]
class SaleReturnItem extends Model
{
    use AppActivityLog, SoftDeletes;

    public const DISPOSITION_SELLABLE = 'sellable';

    public const DISPOSITION_DAMAGED = 'damaged';

    public const DISPOSITION_EXPIRED = 'expired';

    public const DISPOSITION_QUARANTINE = 'quarantine';

    /** @return list<array{value: string, label: string}> */
    public static function dispositionOptions(): array
    {
        return [
            ['value' => self::DISPOSITION_SELLABLE, 'label' => 'Layak dijual'],
            ['value' => self::DISPOSITION_DAMAGED, 'label' => 'Rusak'],
            ['value' => self::DISPOSITION_EXPIRED, 'label' => 'Kedaluwarsa'],
            ['value' => self::DISPOSITION_QUARANTINE, 'label' => 'Karantina'],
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

    public function getSummaryAttribute(): string
    {
        $unit = trim((string) ($this->saleItem->unit_name ?? ''));

        return ((float) $this->quantity).' '.($unit !== '' ? $unit : 'pcs').' '.$this->saleItem->product_name.' · '.$this->disposition_label;
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'base_quantity' => 'decimal:4',
            'refund_amount' => 'decimal:2', 'unit_cost' => 'decimal:4',
            'cost_total' => 'decimal:2',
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
