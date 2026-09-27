<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $invoice_number
 * @property string $payment_method
 * @property string $payment_label
 * @property string $status
 * @property string $refunded_amount
 * @property string $subtotal
 * @property string $discount
 * @property string|null $discount_reason
 * @property string $total
 * @property string|null $payment_reference
 * @property int|null $payment_method_id
 * @property string|null $payment_method_name
 * @property array<mixed>|null $payment_fields
 * @property string $amount_paid
 * @property string $change_amount
 * @property Carbon $completed_at
 * @property Carbon|null $local_date
 * @property string|null $local_time
 * @property int $items_count
 * @property User $cashier
 * @property CashierShift $shift
 */
#[Fillable([
    'business_id', 'location_id', 'invoice_number', 'idempotency_key', 'checkout_fingerprint', 'cashier_shift_id', 'user_id', 'status', 'subtotal',
    'discount', 'item_discount_amount', 'receipt_discount_amount', 'receipt_discount_percentage', 'discount_reason', 'total',
    'payment_method', 'payment_method_id', 'payment_method_name', 'payment_reference', 'payment_fields',
    'amount_paid', 'change_amount', 'refunded_amount', 'completed_at', 'local_date', 'local_time',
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
            'amount_paid' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'payment_fields' => 'array',
            'completed_at' => 'datetime',
            'local_date' => 'date',
        ];
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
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
            $date = $this->local_date->format('Y-m-d');
            $time = (string) $this->local_time;
            if (strlen($time) === 5) {
                $time .= ':00';
            }

            return Carbon::parse($date.' '.$time)->translatedFormat($format);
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

    /**
     * Captured payment field values, filtered to non-empty entries.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    public function paymentFieldEntries(): array
    {
        $entries = [];
        foreach ($this->payment_fields ?? [] as $field) {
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

        return $entries;
    }

    public function getPaymentLabelAttribute(): string
    {
        if (filled($this->payment_method_name)) {
            return (string) $this->payment_method_name;
        }

        return match ($this->payment_method) {
            self::PAYMENT_CASH => 'Tunai',
            self::PAYMENT_QRIS => 'QRIS',
            self::PAYMENT_TRANSFER => 'Transfer',
            default => (string) $this->payment_method,
        };
    }
}
