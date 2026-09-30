<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_CASH_IN ? 'Kas masuk' : 'Kas keluar';
    }

    public function getOccurredAtFormattedAttribute(): string
    {
        return $this->formatLocalTime('occurred_at') ?? '';
    }
}
