<?php

namespace App\Models;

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
 * @property string $receipt_number
 * @property string $type
 * @property string $refund_method
 * @property string $total_amount
 * @property string $reason
 * @property Carbon $processed_at
 * @property User $processor
 * @property Collection<int, SaleReturnItem> $items
 */
#[Fillable(['business_id', 'location_id', 'receipt_number', 'sale_id', 'cashier_shift_id', 'user_id', 'type', 'refund_method', 'total_amount', 'reason', 'processed_at'])]
class SaleReturn extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const TYPE_RETURN = 'return';

    public const TYPE_VOID = 'void';

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_VOID ? 'Pembatalan' : 'Pengembalian';
    }

    public function getItemsSummaryAttribute(): string
    {
        return $this->items
            ->map(fn (SaleReturnItem $item): string => $item->summary)
            ->implode(', ');
    }

    protected function casts(): array
    {
        return ['total_amount' => 'decimal:2', 'processed_at' => 'datetime'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<CashierShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    /** @return BelongsTo<User, $this> */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<SaleReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }
}
