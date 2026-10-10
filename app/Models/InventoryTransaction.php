<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int $id @property string $transaction_number @property string $type @property \Illuminate\Support\Carbon $occurred_at @property string|null $notes @property User|null $user @property Model|null $reference @property \Illuminate\Database\Eloquent\Collection<int, InventoryTransactionLine> $lines @property-read string $type_label @property-read string $occurred_at_label @property-read string $occurred_date_formatted @property-read string $occurred_time_formatted @property-read string|null $reference_number @property-read string|null $reference_url */
#[Fillable(['business_id', 'transaction_number', 'type', 'source_location_id', 'destination_location_id', 'reference_type', 'reference_id', 'idempotency_key', 'user_id', 'occurred_at', 'notes'])]
class InventoryTransaction extends Model
{
    use AppActivityLog, BelongsToBusiness, HasTimezoneConversion, SoftDeletes;

    /** @var array<string, array{label: string, types: list<string>}> */
    public const FILTERS = [
        'receipt' => ['label' => 'Stock Receiving', 'types' => ['stock_receipt', 'purchase_receipt']],
        'issue' => ['label' => 'Stok keluar', 'types' => ['stock_issue']],
        'count' => ['label' => 'Stock Opname', 'types' => ['stock_opname']],
        'adjustment' => ['label' => 'Stock Adjustment', 'types' => ['stock_adjustment']],
        'sale' => ['label' => 'Penjualan', 'types' => ['sale']],
        'sale_return' => ['label' => 'Retur penjualan', 'types' => ['sale_return', 'sale_void']],
        'opening' => ['label' => 'Saldo awal', 'types' => ['opening_balance']],
        'cost_correction' => ['label' => 'Selisih HPP', 'types' => ['cost_correction']],
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return list<array{value: string, label: string}> */
    public static function filterOptions(): array
    {
        $options = [['value' => 'all', 'label' => 'Semua tipe']];
        foreach (self::FILTERS as $value => $filter) {
            $options[] = ['value' => $value, 'label' => $filter['label']];
        }

        return $options;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<InventoryTransactionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryTransactionLine::class);
    }

    /** @return MorphTo<Model, $this> */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('transaction_number', 'like', $like)
            ->orWhere('notes', 'like', $like)
            ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like))
            ->orWhereHas('lines.product', fn (Builder $product) => $product
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes->where('barcode', 'like', $like))));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $filter  A {@see self::FILTERS} key; "all" or null keeps every type.
     */
    public function scopeInFilter(Builder $query, ?string $filter): void
    {
        if ($filter !== null && isset(self::FILTERS[$filter])) {
            $query->whereIn('type', self::FILTERS[$filter]['types']);
        }
    }

    public function getTypeLabelAttribute(): string
    {
        foreach (self::FILTERS as $filter) {
            if (in_array($this->type, $filter['types'], true)) {
                return $filter['label'];
            }
        }

        return $this->type;
    }

    public function getOccurredAtLabelAttribute(): string
    {
        return (string) $this->formatLocalTime('occurred_at', 'd/m/Y H:i', false);
    }

    public function getOccurredDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('occurred_at', 'd M Y', false);
    }

    public function getOccurredTimeFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('occurred_at', 'H:i', false);
    }

    /** Number of the document that caused this movement, such as the sale invoice or receiving number. */
    public function getReferenceNumberAttribute(): ?string
    {
        $reference = $this->reference;

        return match (true) {
            $reference instanceof Sale => $reference->invoice_number,
            $reference instanceof SaleReturn => $reference->receipt_number,
            $reference instanceof StockReceiving, $reference instanceof StockAdjustment => $reference->number,
            $reference instanceof StockOpnameLocation => $reference->stockOpname?->number,
            default => null,
        };
    }

    /** Returns and voids have no page of their own, so they open their sale. */
    public function getReferenceUrlAttribute(): ?string
    {
        $reference = $this->reference;

        return match (true) {
            $reference instanceof Sale => route('sales.show', $reference, false),
            $reference instanceof SaleReturn && $reference->sale !== null => route('sales.show', $reference->sale, false),
            $reference instanceof StockReceiving => route('stock-receivings.show', $reference, false),
            $reference instanceof StockAdjustment => route('inventory.adjustments.show', $reference, false),
            $reference instanceof StockOpnameLocation && $reference->stockOpname !== null => route('inventory.opnames.show', [
                'stockOpname' => $reference->stockOpname,
                'location_run' => $reference->id,
            ], false),
            default => null,
        };
    }
}
