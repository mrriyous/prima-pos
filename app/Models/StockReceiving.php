<?php

namespace App\Models;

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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $location_id
 * @property string $number
 * @property int|null $branch_id
 * @property Carbon $received_at
 * @property string $reason
 * @property string|null $notes
 * @property string $status
 * @property Carbon|null $completed_at
 * @property int|null $completed_by
 * @property int $created_by
 * @property Collection<int, StockReceivingItem> $items
 * @property Collection<int, InventoryTransaction> $inventoryTransactions
 * @property User $creator
 * @property User|null $completedBy
 * @property Location $location
 * @property int $items_count
 * @property-read string $status_label
 * @property-read string $reason_label
 * @property-read string $received_at_date
 * @property-read string $received_at_label
 * @property-read string|null $completed_at_label
 * @property-read string $received_date_formatted
 * @property-read string $created_date_formatted
 * @property-read string $created_time_formatted
 * @property-read string|null $total_cost_label
 */
#[Fillable([
    'number',
    'business_id',
    'location_id',
    'branch_id',
    'received_at',
    'supplier_name',
    'delivery_cost',
    'reason',
    'notes',
    'status',
    'completed_at',
    'completed_by',
    'created_by',
])]
class StockReceiving extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    public const REASON_SUPPLIER_PURCHASE = 'supplier_purchase';

    public const REASON_OPENING_STOCK = 'opening_stock';

    public const REASON_CUSTOMER_RETURN = 'customer_return';

    public const REASON_BONUS = 'bonus';

    public const REASON_STOCK_CORRECTION = 'stock_correction';

    public const REASON_OTHER = 'other';

    /** @return list<string> */
    public static function reasons(): array
    {
        return [
            self::REASON_SUPPLIER_PURCHASE,
            self::REASON_OPENING_STOCK,
            self::REASON_CUSTOMER_RETURN,
            self::REASON_BONUS,
            self::REASON_STOCK_CORRECTION,
            self::REASON_OTHER,
        ];
    }

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            self::REASON_SUPPLIER_PURCHASE => 'Pembelian dari supplier',
            self::REASON_OPENING_STOCK => 'Stok awal',
            self::REASON_CUSTOMER_RETURN => 'Retur pelanggan',
            self::REASON_BONUS => 'Bonus barang',
            self::REASON_STOCK_CORRECTION => 'Koreksi stok',
            self::REASON_OTHER => 'Lainnya',
            default => $reason,
        };
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_COMPLETED => 'Selesai',
            default => $status,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function reasonOptions(): array
    {
        return array_map(fn (string $reason): array => ['value' => $reason, 'label' => self::reasonLabel($reason)], self::reasons());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusLabel($this->status);
    }

    public function getReasonLabelAttribute(): string
    {
        return self::reasonLabel((string) $this->reason);
    }

    public function getReceivedAtDateAttribute(): string
    {
        return (string) $this->getLocalTime('received_at', format: 'Y-m-d');
    }

    public function getReceivedAtLabelAttribute(): string
    {
        return (string) $this->getLocalTime('received_at', format: 'd/m/Y');
    }

    public function getCompletedAtLabelAttribute(): ?string
    {
        return $this->getLocalTime('completed_at', format: 'd/m/Y H:i');
    }

    /** Null while any line still lacks a cost, so a partial sum is never shown as the total. */
    public function getTotalCostLabelAttribute(): ?string
    {
        if ($this->items->contains(fn (StockReceivingItem $item): bool => $item->subtotal === null)) {
            return null;
        }

        return CashierShift::formatRupiah($this->items->sum(fn (StockReceivingItem $item): float => (float) $item->subtotal));
    }

    public function getDeliveryCostLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->delivery_cost);
    }

    public function getLandedTotalLabelAttribute(): ?string
    {
        return $this->total_cost_label === null ? null : CashierShift::formatRupiah((float) $this->items->sum('subtotal') + (float) $this->delivery_cost);
    }

    public function getReceivedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('received_at', 'd M Y', false);
    }

    public function getCreatedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd M Y', false);
    }

    public function getCreatedTimeFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'H:i', false);
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('number', 'like', $like)
            ->orWhere('supplier_name', 'like', $like)
            ->orWhere('notes', 'like', $like)
            ->orWhereHas('creator', fn (Builder $user) => $user->where('name', 'like', $like))
            ->orWhereHas('items.product', fn (Builder $product) => $product
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)));
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $status  A status, or "all"/null for every status.
     */
    public function scopeWithStatus(Builder $query, ?string $status): void
    {
        if (in_array($status, [self::STATUS_DRAFT, self::STATUS_COMPLETED], true)) {
            $query->where('status', $status);
        }
    }

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    /** @return HasMany<StockReceivingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockReceivingItem::class);
    }

    /** @return MorphMany<InventoryTransaction, $this> */
    public function inventoryTransactions(): MorphMany
    {
        return $this->morphMany(InventoryTransaction::class, 'reference');
    }
}
