<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $pos_machine_id
 * @property int $user_id
 * @property string $status
 * @property string $opening_balance
 * @property string|null $closing_counted_balance
 * @property string|null $expected_closing_balance
 * @property string|null $difference
 * @property string|null $closing_notes
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property string $status_label
 * @property string $opened_at_formatted
 * @property string|null $closed_at_formatted
 * @property PosMachine|null $posMachine
 * @property User|null $cashier
 * @property float|null $cash_in_total
 * @property float|null $cash_out_total
 * @property float|null $cash_sales_total
 * @property float|null $cash_returns_total
 * @property int|null $sale_count
 * @property float|null $sales_total
 * @property float|null $refunded_total
 * @property float $expected_balance
 */
#[Fillable([
    'business_id', 'location_id', 'pos_machine_id', 'user_id', 'status', 'active_machine_key', 'opening_balance', 'opened_at',
    'closing_counted_balance', 'expected_closing_balance', 'difference',
    'closing_notes', 'closed_at',
])]
class CashierShift extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected function casts(): array
    {
        return [
            'z_report' => 'array',
            'opening_balance' => 'decimal:2',
            'closing_counted_balance' => 'decimal:2',
            'expected_closing_balance' => 'decimal:2',
            'difference' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PosMachine, $this> */
    public function posMachine(): BelongsTo
    {
        return $this->belongsTo(PosMachine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'cashier_shift_id');
    }

    /** @return Builder<SalePayment> */
    private static function cashSalePayments(): Builder
    {
        return SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereNull('sales.deleted_at')
            ->where('sale_payments.method_code', Sale::PAYMENT_CASH);
    }

    /** @return HasMany<SaleReturn, $this> */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /**
     * @param  Builder<CashierShift>  $query
     * @return Builder<CashierShift>
     */
    public function scopeWithCashTotals(Builder $query): Builder
    {
        return $query
            ->withSum(['movements as cash_in_total' => fn ($movements) => $movements->where('type', CashMovement::TYPE_CASH_IN)], 'amount')
            ->withSum(['movements as cash_out_total' => fn ($movements) => $movements->where('type', CashMovement::TYPE_CASH_OUT)], 'amount')
            ->withSum(['saleReturns as cash_returns_total' => fn ($returns) => $returns->where('refund_method', Sale::PAYMENT_CASH)], 'total_amount')
            ->withSum(['sales as sales_total' => fn ($sales) => $sales->where('status', '!=', Sale::STATUS_VOIDED)], 'total')
            ->withSum(['sales as refunded_total' => fn ($sales) => $sales->where('status', '!=', Sale::STATUS_VOIDED)], 'refunded_amount')
            ->withCount(['sales as sale_count' => fn ($sales) => $sales->where('status', '!=', Sale::STATUS_VOIDED)])
            ->addSelect(['cash_sales_total' => self::cashSalePayments()
                ->selectRaw('SUM(sale_payments.amount)')
                ->whereColumn('sales.cashier_shift_id', 'cashier_shifts.id')]);
    }

    public function getExpectedBalanceAttribute(): float
    {
        $cashIn = isset($this->cash_in_total)
            ? (float) $this->cash_in_total
            : (float) $this->movements()->where('type', CashMovement::TYPE_CASH_IN)->sum('amount');
        $cashOut = isset($this->cash_out_total)
            ? (float) $this->cash_out_total
            : (float) $this->movements()->where('type', CashMovement::TYPE_CASH_OUT)->sum('amount');
        $cashSales = isset($this->cash_sales_total)
            ? (float) $this->cash_sales_total
            : (float) self::cashSalePayments()->where('sales.cashier_shift_id', $this->id)->sum('sale_payments.amount');
        $cashReturns = isset($this->cash_returns_total)
            ? (float) $this->cash_returns_total
            : (float) $this->saleReturns()
                ->where('refund_method', Sale::PAYMENT_CASH)
                ->sum('total_amount');

        return (float) $this->opening_balance + $cashIn - $cashOut + $cashSales - $cashReturns;
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status === self::STATUS_OPEN ? 'Sedang berjalan' : 'Sudah ditutup';
    }

    public function getOpenedAtFormattedAttribute(): string
    {
        return $this->formatLocalTime('opened_at') ?? '';
    }

    public function getClosedAtFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('closed_at');
    }

    public static function formatRupiah(float|string|null $amount): string
    {
        return 'Rp '.number_format((float) ($amount ?? 0), 0, ',', '.');
    }
}
