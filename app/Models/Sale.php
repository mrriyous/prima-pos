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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $invoice_number
 * @property string|null $cashier_username
 * @property string|null $location_code
 * @property string $payment_label
 * @property string $status
 * @property string $refunded_amount
 * @property string $subtotal
 * @property string $discount
 * @property string|null $discount_reason
 * @property string $total
 * @property Carbon $completed_at
 * @property Carbon|null $local_date
 * @property string|null $local_time
 * @property int $items_count
 * @property User $cashier
 * @property CashierShift $shift
 * @property Collection<int, SalePayment> $payments
 */
#[Fillable([
    'business_id', 'location_id', 'location_code', 'invoice_number', 'idempotency_key', 'checkout_fingerprint', 'cashier_shift_id',
    'user_id', 'cashier_username', 'status', 'subtotal', 'discount', 'item_discount_amount', 'receipt_discount_amount',
    'receipt_discount_percentage', 'discount_reason', 'total', 'refunded_amount', 'completed_at', 'local_date', 'local_time',
])]
class Sale extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_VOIDED = 'voided';

    public const PAYMENT_CASH = 'cash';

    public const PAYMENT_QRIS = 'qris';

    public const PAYMENT_TRANSFER = 'transfer';

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'item_discount_amount' => 'decimal:2',
            'receipt_discount_amount' => 'decimal:2',
            'receipt_discount_percentage' => 'decimal:4',
            'total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'completed_at' => 'datetime',
            'local_date' => 'date',
        ];
    }

    /** @return HasMany<SalePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('id');
    }

    /** @return BelongsTo<CashierShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasOne<SaleReceipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(SaleReceipt::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<SaleReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function presentedLocalTime(string $format = 'd M Y, H:i'): ?string
    {
        if ($this->local_date !== null && filled($this->local_time)) {
            return Carbon::parse($this->local_date->format('Y-m-d').' '.$this->local_time)->translatedFormat($format);
        }

        return $this->formatLocalTime('completed_at', $format);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PARTIALLY_REFUNDED => 'Dikembalikan sebagian',
            self::STATUS_REFUNDED => 'Dikembalikan',
            self::STATUS_VOIDED => 'Dibatalkan',
            default => 'Selesai',
        };
    }

    public function primaryPayment(): ?SalePayment
    {
        return $this->payments->first();
    }

    public function paymentMethodCode(): string
    {
        $payment = $this->primaryPayment();

        return $payment === null ? '' : $payment->method_code;
    }

    public function paymentReference(): ?string
    {
        $payment = $this->primaryPayment();

        return $payment === null ? null : $payment->reference;
    }

    public function amountPaid(): float
    {
        return (float) $this->payments->sum(fn (SalePayment $payment): float => (float) $payment->amount_received);
    }

    public function changeAmount(): float
    {
        return (float) $this->payments->sum(fn (SalePayment $payment): float => (float) $payment->change_amount);
    }

    /**
     * Captured payment field values across all payments, filtered to non-empty entries.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    public function paymentFieldEntries(): array
    {
        $entries = [];
        foreach ($this->payments as $payment) {
            foreach ($payment->fields ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }
                $value = trim((string) ($field['value'] ?? ''));
                if ($value === '') {
                    continue;
                }
                $entries[] = [
                    'key' => (string) ($field['key'] ?? ''),
                    'label' => (string) ($field['label'] ?? ''),
                    'value' => $value,
                ];
            }
        }

        return $entries;
    }

    public function getPaymentLabelAttribute(): string
    {
        return $this->payments
            ->map(fn (SalePayment $payment): string => $payment->method_name)
            ->unique()
            ->implode(' + ');
    }
}
