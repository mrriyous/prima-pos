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
 * @property string $billing_cycle
 * @property string|null $provider
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property Carbon|null $grace_ends_at
 */
#[Fillable([
    'business_id', 'status', 'seat_quantity', 'price_per_seat', 'currency', 'billing_cycle',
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

    /** @return array<string, array{name: string, period: string, per: string}> */
    public static function cycleLabels(): array
    {
        return [
            'monthly' => ['name' => 'Bulanan', 'period' => 'bulan', 'per' => 'per bulan'],
            'yearly' => ['name' => 'Tahunan', 'period' => 'tahun', 'per' => 'per tahun'],
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_TRIALING => 'Trial',
            self::STATUS_ACTIVE => 'Aktif',
            self::STATUS_PAST_DUE => 'Lewat jatuh tempo',
            default => 'Tidak aktif',
        };
    }

    public function getBillingCycleNameAttribute(): string
    {
        return self::cycleLabels()[$this->billing_cycle]['name'] ?? 'Bulanan';
    }

    public function getBillingCyclePeriodAttribute(): string
    {
        return self::cycleLabels()[$this->billing_cycle]['period'] ?? 'bulan';
    }

    public function getPeriodEndsAtDisplayAttribute(): ?string
    {
        $end = $this->status === self::STATUS_TRIALING
            ? $this->trial_ends_at
            : $this->current_period_ends_at;

        return $end?->locale('id')->translatedFormat('j F Y');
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
