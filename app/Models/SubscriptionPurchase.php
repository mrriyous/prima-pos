<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $purchase_type
 * @property int $previous_seat_quantity
 * @property int $seat_quantity
 * @property int $seat_delta
 * @property int $price_per_seat
 * @property int $price
 * @property string $billing_cycle
 * @property int|null $proration_days
 * @property int|null $billing_period_days
 * @property Carbon|null $billing_period_starts_at
 * @property Carbon|null $billing_period_ends_at
 * @property string $currency
 * @property string $status
 * @property string $transaction_number
 * @property Carbon|null $created_at
 * @property SubscriptionPurchasePayment|null $reusablePayment
 */
class SubscriptionPurchase extends Model
{
    use SoftDeletes;

    public const TYPE_ACTIVATION = 'activation';

    public const TYPE_SEAT_ADDITION = 'seat_addition';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'business_id', 'user_id', 'purchase_type', 'previous_seat_quantity',
        'seat_quantity', 'seat_delta', 'price_per_seat', 'price', 'currency',
        'billing_cycle', 'status', 'transaction_number', 'proration_days', 'billing_period_days',
        'billing_period_starts_at', 'billing_period_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'seat_quantity' => 'integer',
            'previous_seat_quantity' => 'integer',
            'seat_delta' => 'integer',
            'price_per_seat' => 'integer',
            'price' => 'integer',
            'proration_days' => 'integer',
            'billing_period_days' => 'integer',
            'billing_period_starts_at' => 'datetime',
            'billing_period_ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SubscriptionPurchase $purchase): void {
            if ($purchase->transaction_number) {
                return;
            }

            do {
                $number = now()->format('Ymd').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while (static::withTrashed()->where('transaction_number', $number)->exists());

            $purchase->transaction_number = $number;
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PAID => 'Lunas',
            self::STATUS_PENDING => match ($this->manualPayment?->status) {
                SubscriptionPurchasePayment::STATUS_REVIEW => 'Menunggu verifikasi',
                SubscriptionPurchasePayment::STATUS_REJECTED => 'Perlu perbaikan',
                default => 'Menunggu pembayaran',
            },
            default => $this->status,
        };
    }

    public function getBillingCycleNameAttribute(): string
    {
        return Subscription::cycleLabels()[$this->billing_cycle]['name'] ?? 'Bulanan';
    }

    public function getDescriptionAttribute(): string
    {
        if ($this->purchase_type === self::TYPE_SEAT_ADDITION) {
            return "Tambah {$this->seat_delta} Mesin POS · {$this->billing_cycle_name}";
        }

        return "Langganan {$this->seat_quantity} Mesin POS · {$this->billing_cycle_name}";
    }

    public function getPriceFormattedAttribute(): string
    {
        return CashierShift::formatRupiah($this->price);
    }

    public function getCreatedAtDisplayAttribute(): string
    {
        return $this->created_at
            ? $this->created_at->translatedFormat('j F Y')
            : '—';
    }

    public function getBillingPeriodEndsAtDisplayAttribute(): ?string
    {
        return $this->billing_period_ends_at?->translatedFormat('j F Y');
    }

    /** @return HasMany<SubscriptionPurchasePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPurchasePayment::class);
    }

    /**
     * The newest pending payment link that has not expired, so the owner is
     * sent back to the same Mayar checkout instead of a duplicate invoice.
     *
     * @return HasOne<SubscriptionPurchasePayment, $this>
     */
    public function reusablePayment(): HasOne
    {
        return $this->hasOne(SubscriptionPurchasePayment::class)
            ->where('status', SubscriptionPurchasePayment::STATUS_PENDING)
            ->where('expired_at', '>', now())
            ->whereNotNull('mayar_link')
            ->latestOfMany();
    }

    /** @param  Builder<static>  $query */
    public function scopeForBusiness(Builder $query, int $businessId): void
    {
        $query->where('business_id', $businessId);
    }

    /** @param  Builder<static>  $query */
    public function scopeNumbered(Builder $query, string $transactionNumber): void
    {
        $query->where('transaction_number', $transactionNumber);
    }

    /**
     * A pending purchase from the last day with the exact same quote, reused
     * when the owner submits checkout twice.
     *
     * @param  Builder<static>  $query
     * @param  array{purchase_type: string, seat_quantity: int, seat_delta: int, price: int, billing_cycle: string, proration_days: int|null, billing_period_ends_at: Carbon|null}  $quote
     */
    public function scopeMatchingPendingQuote(Builder $query, array $quote): void
    {
        $query->where('status', self::STATUS_PENDING)
            ->where('purchase_type', $quote['purchase_type'])
            ->where('seat_quantity', $quote['seat_quantity'])
            ->where('seat_delta', $quote['seat_delta'])
            ->where('price', $quote['price'])
            ->where('billing_cycle', $quote['billing_cycle'])
            ->where('proration_days', $quote['proration_days'])
            ->where('billing_period_ends_at', $quote['billing_period_ends_at'])
            ->where('created_at', '>', now()->subDay());
    }

    public function manualPayment(): HasOne
    {
        return $this->hasOne(SubscriptionPurchasePayment::class)
            ->where('provider', SubscriptionPurchasePayment::PROVIDER_MANUAL)->latestOfMany();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
