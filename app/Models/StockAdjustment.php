<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/** @property Carbon|null $adjusted_at @property-read string $adjusted_date_formatted */
#[Fillable(['business_id', 'location_id', 'number', 'reason', 'adjusted_at', 'status', 'notes', 'created_by', 'completed_at'])]
class StockAdjustment extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion;

    /** Saved lines only; stock has not moved yet. */
    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    public const REASON_DAMAGED = 'damaged';

    public const REASON_EXPIRED = 'expired';

    public const REASON_LOST = 'lost';

    public const REASON_INTERNAL_USE = 'internal_use';

    public const REASON_CORRECTION = 'correction';

    /** @return list<string> */
    public static function reasons(): array
    {
        return [self::REASON_DAMAGED, self::REASON_EXPIRED, self::REASON_LOST, self::REASON_INTERNAL_USE, self::REASON_CORRECTION];
    }

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            self::REASON_DAMAGED => 'Rusak',
            self::REASON_EXPIRED => 'Kedaluwarsa',
            self::REASON_LOST => 'Hilang',
            self::REASON_INTERNAL_USE => 'Pemakaian internal',
            self::REASON_CORRECTION => 'Koreksi',
            default => $reason,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function reasonOptions(): array
    {
        return array_map(fn (string $reason): array => ['value' => $reason, 'label' => self::reasonLabel($reason)], self::reasons());
    }

    protected function casts(): array
    {
        return ['adjusted_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function getAdjustedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('adjusted_at', 'd M Y', false);
    }

    public function getCompletedAtLabelAttribute(): ?string
    {
        return $this->getLocalTime('completed_at', format: 'd/m/Y H:i');
    }

    public function getCreatedAtLabelAttribute(): string
    {
        return (string) $this->getLocalTime('created_at', format: 'd/m/Y H:i');
    }

    public function getCreatedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd M Y', false);
    }

    public function getCreatedTimeFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'H:i', false);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->isDraft() ? 'Draft' : 'Selesai';
    }

    public function getReasonLabelAttribute(): string
    {
        return self::reasonLabel((string) $this->reason);
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $reasons = array_values(array_filter(
            self::reasons(),
            fn (string $reason): bool => str_contains(mb_strtolower(self::reasonLabel($reason)), mb_strtolower($term)),
        ));
        $query->where(fn (Builder $inner) => $inner
            ->where('number', 'like', $like)
            ->orWhereIn('reason', $reasons)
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

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /** @return HasMany<StockAdjustmentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return MorphMany<InventoryTransaction, $this> */
    public function inventoryTransactions(): MorphMany
    {
        return $this->morphMany(InventoryTransaction::class, 'reference');
    }
}
