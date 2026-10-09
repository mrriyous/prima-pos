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

/** @property int $id @property string $transaction_number @property string $type @property \Illuminate\Support\Carbon $occurred_at @property string|null $notes @property User|null $user @property \Illuminate\Database\Eloquent\Collection<int, InventoryTransactionLine> $lines @property-read string $type_label @property-read string $occurred_at_label @property-read float|null $balance_after */
#[Fillable(['business_id', 'transaction_number', 'type', 'source_location_id', 'destination_location_id', 'reference_type', 'reference_id', 'idempotency_key', 'user_id', 'occurred_at', 'notes'])]
class InventoryTransaction extends Model
{
    use AppActivityLog, BelongsToBusiness, HasTimezoneConversion, SoftDeletes;

    /** @var array<string, array{label: string, types: list<string>}> */
    public const FILTERS = [
        'receipt' => ['label' => 'Penerimaan', 'types' => ['stock_receipt', 'purchase_receipt']],
        'issue' => ['label' => 'Stok keluar', 'types' => ['stock_issue']],
        'count' => ['label' => 'Stok opname', 'types' => ['stock_opname']],
        'adjustment' => ['label' => 'Penyesuaian stok', 'types' => ['stock_adjustment']],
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

    public function getBalanceAfterAttribute(): ?float
    {
        $line = $this->lines->first();

        return $line ? (float) $line->balance_quantity_after : null;
    }
}
