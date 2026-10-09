<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\HasTimezoneConversion;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property int $product_unit_id
 * @property int|null $location_id
 * @property bool $is_main_price
 * @property string $amount
 * @property string $amount_wholesale
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property string|null $change_reason
 * @property int|null $created_by
 * @property bool $is_active
 * @property Product $product
 * @property ProductUnit $unit
 * @property Location|null $location
 * @property User|null $creator
 * @property-read string $scope_label
 * @property-read string $amount_label
 * @property-read string $amount_wholesale_label
 * @property-read string|null $starts_at_label
 * @property-read string|null $ends_at_label
 * @property-read string|null $updated_date
 * @property-read string|null $updated_time
 * @property-read string|null $starts_date
 * @property-read string|null $starts_time
 * @property-read string|null $ends_date
 * @property-read string|null $ends_time
 * @property-read string $active_period
 * @property-read string $status
 * @property-read string $status_label
 * @property-read string $delete_description
 */
#[Fillable(['product_id', 'product_unit_id', 'location_id', 'is_main_price', 'amount', 'amount_wholesale', 'starts_at', 'ends_at', 'change_reason', 'created_by', 'is_active'])]
class ProductPrice extends Model
{
    use AppActivityLog, HasTimezoneConversion, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (ProductPrice $price): void {
            $price->product_id ??= $price->unit->product_id;
            $price->starts_at ??= now();
        });
    }

    protected function casts(): array
    {
        return ['is_main_price' => 'boolean', 'amount' => 'decimal:2', 'amount_wholesale' => 'decimal:2', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isEffectiveAt(CarbonInterface $at): bool
    {
        return ! $this->trashed()
            && $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }

    public function getScopeLabelAttribute(): string
    {
        return $this->location?->name ?? 'Semua lokasi';
    }

    /** The amount charged for a sale line of the given SaleItem price type. */
    public function amountFor(string $priceType): float
    {
        return (float) ($priceType === SaleItem::PRICE_WHOLESALE ? $this->amount_wholesale : $this->amount);
    }

    public function hasAmounts(float $amount, float $amountWholesale): bool
    {
        return round((float) $this->amount, 2) === round($amount, 2)
            && round((float) $this->amount_wholesale, 2) === round($amountWholesale, 2);
    }

    public function getAmountLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->amount);
    }

    public function getAmountWholesaleLabelAttribute(): string
    {
        return CashierShift::formatRupiah($this->amount_wholesale);
    }

    public function getStartsAtLabelAttribute(): ?string
    {
        return $this->formatLocalTime('starts_at', 'd M Y H:i');
    }

    public function getEndsAtLabelAttribute(): ?string
    {
        return $this->formatLocalTime('ends_at', 'd M Y H:i');
    }

    public function getUpdatedDateAttribute(): ?string
    {
        return $this->formatLocalTime('updated_at', 'd M Y');
    }

    public function getUpdatedTimeAttribute(): ?string
    {
        return $this->formatLocalTime('updated_at', 'H:i', false);
    }

    public function getStartsDateAttribute(): ?string
    {
        return $this->formatLocalTime('starts_at', 'Y-m-d', false);
    }

    public function getStartsTimeAttribute(): ?string
    {
        return $this->formatLocalTime('starts_at', 'H:i', false);
    }

    public function getEndsDateAttribute(): ?string
    {
        return $this->formatLocalTime('ends_at', 'Y-m-d', false);
    }

    public function getEndsTimeAttribute(): ?string
    {
        return $this->formatLocalTime('ends_at', 'H:i', false);
    }

    public function getActivePeriodAttribute(): string
    {
        $start = $this->starts_at_label;
        $end = $this->ends_at_label;

        return match (true) {
            $start !== null && $end !== null => "{$start} - {$end}",
            $end !== null => "Sampai {$end}",
            $start !== null => "Mulai dari {$start}",
            default => 'Tanpa batas waktu',
        };
    }

    public function getStatusAttribute(): string
    {
        return match (true) {
            $this->trashed() => 'cancelled',
            $this->starts_at?->isFuture() === true => 'scheduled',
            $this->ends_at !== null && $this->ends_at->lte(now()) => 'ended',
            ! $this->is_active => 'cancelled',
            default => 'current',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'cancelled' => 'Dihapus',
            'scheduled' => 'Terjadwal',
            'ended' => 'Berakhir',
            default => 'Berlaku',
        };
    }

    public function getDeleteDescriptionAttribute(): string
    {
        return $this->status === 'scheduled'
            ? "Harga {$this->amount_label} untuk {$this->scope_label} tidak jadi berlaku pada {$this->starts_at_label}."
            : "Harga {$this->amount_label} untuk {$this->scope_label} berhenti berlaku sekarang. Riwayat transaksi tetap tersimpan.";
    }

    protected function timezoneOffsetForConversion(): ?int
    {
        return $this->location?->timezone_offset;
    }
}
