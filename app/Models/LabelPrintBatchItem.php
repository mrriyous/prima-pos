<?php

namespace App\Models;

use App\Support\Code128Barcode;
use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * @property string|null $barcode
 * @property int $quantity
 * @property string|null $sale_price
 * @property-read array{bars: list<array{x: int, width: int}>, width: int}|null $barcode_graphic
 */
#[Fillable([
    'label_print_batch_id', 'product_id', 'product_unit_id', 'product_name', 'unit_name',
    'unit_abbreviation', 'sku', 'barcode', 'barcode_symbology', 'sale_price', 'quantity',
])]
class LabelPrintBatchItem extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return ['sale_price' => 'decimal:2'];
    }

    public function getSalePriceFormattedAttribute(): string
    {
        return $this->sale_price === null
            ? '—'
            : CashierShift::formatRupiah($this->sale_price);
    }

    /**
     * Code 128 bars for the label; null when there is no barcode or it holds
     * characters Code 128 cannot encode, so the label prints without bars.
     *
     * @return array{bars: list<array{x: int, width: int}>, width: int}|null
     */
    public function getBarcodeGraphicAttribute(): ?array
    {
        if (blank($this->barcode)) {
            return null;
        }

        try {
            return Code128Barcode::encode($this->barcode);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @return BelongsTo<LabelPrintBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LabelPrintBatch::class, 'label_print_batch_id');
    }
}
