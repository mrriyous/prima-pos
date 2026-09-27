<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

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

    /** @return BelongsTo<LabelPrintBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LabelPrintBatch::class, 'label_print_batch_id');
    }
}
