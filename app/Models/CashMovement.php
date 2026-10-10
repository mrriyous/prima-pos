<?php

namespace App\Models;

use App\Facades\Timezone;
use App\Traits\AppActivityLog;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $cashier_shift_id
 * @property int $user_id
 * @property string $type
 * @property string $amount
 * @property string $reason
 * @property Carbon $occurred_at
 * @property string $type_label
 * @property string $occurred_at_formatted
 * @property-read string $occurred_date_formatted
 * @property-read string $occurred_time_formatted
 * @property-read string $amount_formatted
 * @property CashierShift|null $shift
 * @property User|null $user
 */
#[Fillable(['client_movement_id', 'cashier_shift_id', 'user_id', 'type', 'amount', 'reason', 'occurred_at'])]
class CashMovement extends Model
{
    use AppActivityLog, HasTimezoneConversion, SoftDeletes;

    public const TYPE_CASH_IN = 'cash_in';

    public const TYPE_CASH_OUT = 'cash_out';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<CashierShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Movements have no business or location column of their own; going through the Shift
     * applies its tenant and location scopes, so this must run on every management query.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAtLocation(Builder $query, ?int $locationId): void
    {
        $query->whereHas('shift', fn (Builder $shift) => $shift->atLocation($locationId));
    }

    /** @param  Builder<static>  $query */
    public function scopeOfType(Builder $query, ?string $type): void
    {
        if (in_array($type, [self::TYPE_CASH_IN, self::TYPE_CASH_OUT], true)) {
            $query->where('type', $type);
        }
    }

    /** @param  Builder<static>  $query */
    public function scopeOccurredBetweenLocalDays(Builder $query, ?string $from, ?string $to): void
    {
        if (filled($from)) {
            $query->where('occurred_at', '>=', Timezone::localDayToUtcRange($from)[0]);
        }
        if (filled($to)) {
            $query->where('occurred_at', '<=', Timezone::localDayToUtcRange($to)[1]);
        }
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('reason', 'like', $like)
            ->orWhereHas('shift', fn (Builder $shift) => $shift->search($term)));
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_CASH_IN ? 'Kas masuk' : 'Kas keluar';
    }

    public function getOccurredAtFormattedAttribute(): string
    {
        return $this->formatLocalTime('occurred_at') ?? '';
    }

    public function getOccurredDateFormattedAttribute(): string
    {
        return $this->formatLocalTime('occurred_at', 'd M Y') ?? '';
    }

    public function getOccurredTimeFormattedAttribute(): string
    {
        return $this->formatLocalTime('occurred_at', 'H:i', false) ?? '';
    }

    public function getAmountFormattedAttribute(): string
    {
        return CashierShift::formatRupiah($this->amount);
    }
}
