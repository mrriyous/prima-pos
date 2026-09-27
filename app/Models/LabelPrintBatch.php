<?php

namespace App\Models;

use App\Services\Catalog\LabelPrintingService;
use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $batch_number
 * @property string $label_type
 * @property string $template
 * @property array<string, bool> $options
 * @property int $total_labels
 * @property Carbon $generated_at
 * @property Collection<int, LabelPrintBatchItem> $items
 */
#[Fillable([
    'business_id', 'location_id', 'batch_number', 'created_by', 'reprint_of_id', 'label_type', 'template',
    'label_width_mm', 'label_height_mm', 'options', 'item_count', 'total_labels', 'generated_at',
])]
class LabelPrintBatch extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const TYPE_PRODUCT_BARCODE = 'product_barcode';

    public const TYPE_SHELF_PRICE = 'shelf_price';

    public const TYPE_PRODUCT_INFO = 'product_info';

    public function getLabelTypeLabelAttribute(): string
    {
        return match ($this->label_type) {
            self::TYPE_PRODUCT_BARCODE => 'Barcode produk',
            self::TYPE_SHELF_PRICE => 'Harga rak',
            self::TYPE_PRODUCT_INFO => 'Informasi produk',
            default => $this->label_type,
        };
    }

    public function getTemplateLabelAttribute(): string
    {
        return LabelPrintingService::TEMPLATES[$this->template]['label'] ?? $this->template;
    }

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'label_width_mm' => 'decimal:2',
            'label_height_mm' => 'decimal:2',
            'generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<LabelPrintBatch, $this> */
    public function reprintOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reprint_of_id');
    }

    /** @return HasMany<LabelPrintBatchItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LabelPrintBatchItem::class);
    }
}
