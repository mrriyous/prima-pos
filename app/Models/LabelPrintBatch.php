<?php

namespace App\Models;

use App\Services\Catalog\LabelPrintingService;
use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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

    public const TYPES = [
        self::TYPE_PRODUCT_BARCODE => ['label' => 'Barcode produk', 'description' => 'Nama, harga, unit, dan barcode yang dapat dipindai.'],
        self::TYPE_SHELF_PRICE => ['label' => 'Harga rak', 'description' => 'Harga besar dan identitas produk untuk rak toko.'],
        self::TYPE_PRODUCT_INFO => ['label' => 'Informasi produk', 'description' => 'Nama, SKU, unit, dan informasi ringkas produk.'],
    ];

    /** @return array<int, array{value: string, label: string, description: string}> */
    public static function typeOptions(): array
    {
        return collect(self::TYPES)
            ->map(fn (array $type, string $value): array => ['value' => $value, ...$type])
            ->values()
            ->all();
    }

    /** @return array<int, array{value: string, label: string, width: float, height: float, page: string}> */
    public static function templateOptions(): array
    {
        return collect(LabelPrintingService::TEMPLATES)
            ->map(fn (array $template, string $value): array => [
                'value' => $value,
                'label' => $template['label'],
                'width' => $template['width'],
                'height' => $template['height'],
                'page' => $template['page'],
            ])
            ->values()
            ->all();
    }

    public function getLabelTypeLabelAttribute(): string
    {
        return self::TYPES[$this->label_type]['label'] ?? $this->label_type;
    }

    /**
     * Matches the batch number or any printed item's name, SKU, or barcode.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('batch_number', 'like', $like)
            ->orWhereHas('items', fn (Builder $items) => $items
                ->where('product_name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like)));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $type  Label type; null or "all" leaves the query unfiltered.
     */
    public function scopeOfType(Builder $query, ?string $type): void
    {
        if ($type !== null && $type !== 'all') {
            $query->where('label_type', $type);
        }
    }

    /**
     * One entry per physical label, with the barcode pre-rendered for the print sheet.
     *
     * @return list<array{item: LabelPrintBatchItem, barcode_graphic: array{bars: list<array{x: int, width: int}>, width: int}|null}>
     */
    public function printSheet(): array
    {
        $labels = [];
        foreach ($this->items as $item) {
            $graphic = $item->barcode_graphic;
            for ($copy = 0; $copy < $item->quantity; $copy++) {
                $labels[] = ['item' => $item, 'barcode_graphic' => $graphic];
            }
        }

        return $labels;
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
