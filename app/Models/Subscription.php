<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property string $status
 * @property int $seat_quantity
 * @property int $price_per_seat
 * @property string|null $provider
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property Carbon|null $grace_ends_at
 */
#[Fillable([
    'business_id', 'status', 'seat_quantity', 'price_per_seat', 'currency',
    'trial_ends_at', 'current_period_starts_at', 'current_period_ends_at',
    'grace_ends_at', 'provider', 'provider_reference',
])]
class Subscription extends Model
{
    use BelongsToBusiness, SoftDeletes;

    public const STATUS_TRIALING = 'trialing';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_EXPIRED = 'expired';

    protected function casts(): array
    {
        return [
            'seat_quantity' => 'integer',
            'price_per_seat' => 'integer',
            'trial_ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
        ];
    }

    public function permitsPosOperations(): bool
    {
        if ($this->status === self::STATUS_TRIALING) {
            return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
        }
        if ($this->status === self::STATUS_ACTIVE) {
            return $this->current_period_ends_at === null || $this->current_period_ends_at->isFuture();
        }

        return $this->status === self::STATUS_PAST_DUE
            && $this->grace_ends_at !== null
            && $this->grace_ends_at->isFuture();
    }
}
