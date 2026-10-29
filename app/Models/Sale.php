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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $business_id
 * @property int|null $location_id
 * @property string $invoice_number
 * @property string|null $cashier_username
 * @property string|null $location_code
 * @property string $payment_label
 * @property string $status
 * @property string $refunded_amount
 * @property string $gross_subtotal Quantity × price before any discount.
 * @property string $subtotal After item discounts, before the receipt discount; the receipt's "Subtotal".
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
 * @property Collection<int, SaleItem> $items
 * @property Collection<int, SaleReturn> $returns
 * @property Location|null $location
 * @property SaleReceipt|null $firstReceipt
 * @property int $cashier_shift_id
 * @property string $item_discount_amount
 * @property string $receipt_discount_amount
 * @property string|null $receipt_discount_percentage
 * @property-read float $net_total
 * @property-read bool $has_returnable_items
 * @property-read bool $is_voidable
 */
#[Fillable([
    'business_id', 'location_id', 'location_code', 'invoice_number', 'idempotency_key', 'checkout_fingerprint', 'cashier_shift_id',
    'user_id', 'cashier_username', 'status', 'gross_subtotal', 'subtotal', 'discount', 'item_discount_amount', 'receipt_discount_amount',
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

    protected $appends = [
        'local_date_formatted',
        'local_time_formatted',
    ];

    protected function casts(): array
    {
        return [
            'gross_subtotal' => 'decimal:2',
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

    public function getLocalDateFormattedAttribute(): string
    {
        return Carbon::parse($this->local_date)->format('d M Y');
    }

    public function getLocalTimeFormattedAttribute(): string
    {
        return Carbon::parse('2000-01-01 '.$this->local_time)->format('H:i');
    }

    /** Indonesian percentage with up to two decimals, e.g. "12,5%". */
    public static function formatPercentage(float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').'%';
    }

    public function getReceiptDiscountPercentageLabelAttribute(): ?string
    {
        return $this->receipt_discount_percentage === null ? null : self::formatPercentage($this->receipt_discount_percentage);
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

    /** @return HasMany<SaleReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(SaleReceipt::class);
    }

    /**
     * The receipt text printed at checkout.
     *
     * @return HasOne<SaleReceipt, $this>
     */
    public function firstReceipt(): HasOne
    {
        return $this->hasOne(SaleReceipt::class)->oldestOfMany();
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

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('invoice_number', 'like', $like)
            ->orWhereHas('items', fn (Builder $items) => $items
                ->where('product_name', 'like', $like)
                ->orWhere('barcode', 'like', $like)));
    }

    /** @param  Builder<static>  $query */
    public function scopePaidWith(Builder $query, ?string $methodCode): void
    {
        if (filled($methodCode)) {
            $query->whereHas('payments', fn (Builder $payments) => $payments->where('method_code', $methodCode));
        }
    }

    /** @param  Builder<static>  $query */
    public function scopeAtLocation(Builder $query, ?int $locationId): void
    {
        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }
    }

    /** @param  Builder<static>  $query */
    public function scopeOnMachine(Builder $query, ?int $machineId): void
    {
        if ($machineId !== null) {
            $query->whereIn('cashier_shift_id', CashierShift::query()->withTrashed()->where('pos_machine_id', $machineId)->select('id'));
        }
    }

    /**
     * What a sales history row shows. Deleted shifts and machines still name where a past sale was rung up.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithHistoryDetails(Builder $query): void
    {
        $query->with([
            'cashier',
            'location:id,name',
            'payments',
            'shift' => fn ($shift) => $shift->withTrashed(),
        ])->withCount('items');
    }

    /**
     * What the sale detail page shows. Deleted staff, locations, shifts, and machines still name who and where.
     *
     * @return $this
     */
    public function loadDetails(): static
    {
        return $this->load([
            'items.returnItems',
            'items.productUnit',
            'cashier' => fn ($cashier) => $cashier->withTrashed(),
            'location' => fn ($location) => $location->withTrashed(),
            'payments',
            'shift' => fn ($shift) => $shift->withTrashed(),
            'firstReceipt',
            'returns.processor' => fn ($processor) => $processor->withTrashed(),
            'returns.items.saleItem',
        ]);
    }

    /**
     * An empty set of shifts matches no sales.
     *
     * @param  Builder<static>  $query
     * @param  Collection<int, CashierShift>  $shifts
     */
    public function scopeInShifts(Builder $query, Collection $shifts): void
    {
        $query->whereIn('cashier_shift_id', $shifts->modelKeys());
    }

    /** @param  Builder<static>  $query */
    public function scopeInvoiceContains(Builder $query, ?string $text): void
    {
        $text = trim((string) $text);
        if ($text !== '') {
            $query->where('invoice_number', 'like', '%'.addcslashes($text, '%_\\').'%');
        }
    }

    /** The highest numeric suffix already used after the machine's offline invoice prefix. */
    public static function lastSequenceForPrefix(int $machineId, string $prefix): int
    {
        return (int) self::query()
            ->onMachine($machineId)
            ->where('invoice_number', 'like', addcslashes($prefix, '%_\\').'%')
            ->pluck('invoice_number')
            ->map(fn (string $number): string => substr($number, strlen($prefix)))
            ->filter(fn (string $suffix): bool => $suffix !== '' && ctype_digit($suffix))
            ->map(fn (string $suffix): int => (int) $suffix)
            ->max();
    }

    /** @param  Builder<static>  $query */
    public function scopeNotVoided(Builder $query): void
    {
        $query->where('status', '!=', self::STATUS_VOIDED);
    }

    /** What the store kept after refunds. */
    public function getNetTotalAttribute(): float
    {
        return (float) $this->total - (float) $this->refunded_amount;
    }

    public function getHasReturnableItemsAttribute(): bool
    {
        return $this->status !== self::STATUS_VOIDED
            && $this->items->contains(fn (SaleItem $item): bool => $item->returnable_quantity > 0);
    }

    /** A void reverses the whole sale, so it is only allowed while the sale's own shift is still open. */
    public function getIsVoidableAttribute(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->shift->status === CashierShift::STATUS_OPEN;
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

    public function getStatusBadgeClassAttribute(): string
    {
        return $this->status === self::STATUS_COMPLETED
            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
            : 'border-amber-200 bg-amber-50 text-amber-800';
    }

    public function getItemsCountLabelAttribute(): string
    {
        return $this->items->count().' produk';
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
        return $this->payments
            ->flatMap(fn (SalePayment $payment): array => $payment->fieldEntries())
            ->values()
            ->all();
    }

    public function getPaymentLabelAttribute(): string
    {
        return $this->payments
            ->map(fn (SalePayment $payment): string => $payment->method_name)
            ->unique()
            ->implode(' + ');
    }
}
