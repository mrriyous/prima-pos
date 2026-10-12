<?php

namespace App\Models;

use App\Facades\Timezone;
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
 * @property int|null $business_id
 * @property int|null $location_id
 * @property string|null $location_name
 * @property string|null $location_code
 * @property int $pos_machine_id
 * @property string|null $pos_machine_name
 * @property string|null $pos_machine_code
 * @property int $user_id
 * @property string|null $cashier_name
 * @property string|null $cashier_username
 * @property string $status
 * @property string|null $close_method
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
 * @property-read string $opened_date_formatted
 * @property-read string $opened_time_formatted
 * @property-read string|null $closed_date_formatted
 * @property-read string|null $closed_time_formatted
 * @property-read string|null $closing_counted_balance_formatted
 * @property-read string|null $difference_formatted
 * @property-read string|null $difference_status
 * @property-read string $report_url
 * @property-read string $cash_report_url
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
 * @property-read float $expected_cash
 * @property-read float $net_sales
 * @property array<string, mixed>|null $z_report
 */
#[Fillable([
    'business_id', 'location_id', 'location_name', 'location_code', 'pos_machine_id', 'pos_machine_name', 'pos_machine_code',
    'user_id', 'cashier_name', 'cashier_username', 'status', 'close_method', 'active_machine_key', 'opening_balance', 'opened_at',
    'closing_counted_balance', 'expected_closing_balance', 'difference',
    'closing_notes', 'closed_at',
])]
class CashierShift extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const CLOSE_COUNTED = 'counted';

    /** A manager used Hentikan Shift; nobody counted the cash. */
    public const CLOSE_FORCE_STOPPED = 'force_stopped';

    /** Device or staff access was revoked; nobody counted the cash. */
    public const CLOSE_ACCESS_REVOKED = 'access_revoked';

    /** Names and codes are frozen when the Shift opens so later renames or deletions do not rewrite history. */
    protected static function booted(): void
    {
        static::creating(function (CashierShift $shift): void {
            $machine = $shift->posMachine;
            $cashier = $shift->cashier;
            $location = $shift->location;
            $shift->pos_machine_name ??= $machine?->name;
            $shift->pos_machine_code ??= $machine?->code;
            $shift->cashier_name ??= $cashier?->name;
            $shift->cashier_username ??= $cashier?->username;
            $shift->location_name ??= $location?->name;
            $shift->location_code ??= $location?->code;
        });
    }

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

    /** @param  Builder<static>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::STATUS_OPEN);
    }

    /** @param  Builder<static>  $query */
    public function scopeClosed(Builder $query): void
    {
        $query->where('status', self::STATUS_CLOSED);
    }

    /** @param  Builder<static>  $query */
    public function scopeOnMachine(Builder $query, int $machineId): void
    {
        $query->where('pos_machine_id', $machineId);
    }

    /** @param  Builder<static>  $query */
    public function scopeRunBy(Builder $query, User $cashier, PosMachine $machine): void
    {
        $query->where('user_id', $cashier->id)->where('pos_machine_id', $machine->id);
    }

    /**
     * What the cashier app's shift screen shows: totals, the last five sales and cash movements.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithOverview(Builder $query): void
    {
        $query->withCashTotals()->with([
            'movements' => fn ($movements) => $movements->with('user')->latest('occurred_at')->limit(5),
            'sales' => fn ($sales) => $sales->where('status', '!=', Sale::STATUS_VOIDED)->with(['items', 'payments'])->latest('completed_at')->limit(5),
        ]);
    }

    public function isRunBy(User $cashier, PosMachine $machine): bool
    {
        return (int) $this->user_id === (int) $cashier->id && (int) $this->pos_machine_id === (int) $machine->id;
    }

    /**
     * Shifts that were running at any point between the two local days; either bound may be omitted.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActiveBetweenLocalDays(Builder $query, ?string $from, ?string $to): void
    {
        if (filled($to)) {
            $query->where('opened_at', '<=', Timezone::localDayToUtcRange($to)[1]);
        }
        if (filled($from)) {
            $query->where(fn (Builder $inner) => $inner
                ->where('status', self::STATUS_OPEN)
                ->orWhere('closed_at', '>=', Timezone::localDayToUtcRange($from)[0]));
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
            ->where('cashier_name', 'like', $like)
            ->orWhere('cashier_username', 'like', $like)
            ->orWhere('pos_machine_name', 'like', $like)
            ->orWhere('pos_machine_code', 'like', $like)
            ->orWhere('location_name', 'like', $like)
            ->orWhere('location_code', 'like', $like));
    }

    /** @param  Builder<static>  $query */
    public function scopeAtLocation(Builder $query, ?int $locationId): void
    {
        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }
    }

    /** @param  Builder<static>  $query */
    public function scopeWithStatus(Builder $query, ?string $status): void
    {
        if (in_array($status, [self::STATUS_OPEN, self::STATUS_CLOSED], true)) {
            $query->where('status', $status);
        }
    }

    /** Cash the drawer should hold: live while open, the figure frozen at close afterwards. */
    public function getExpectedCashAttribute(): float
    {
        return $this->status === self::STATUS_OPEN
            ? $this->expected_balance
            : (float) $this->expected_closing_balance;
    }

    /** Requires withCashTotals(). */
    public function getNetSalesAttribute(): float
    {
        return (float) $this->sales_total - (float) $this->refunded_total;
    }

    /**
     * Net takings per payment method; refunds are spread across a sale's payments pro rata.
     * Cash is listed first because it is what the drawer count is checked against.
     *
     * @return list<array{code: string, name: string, sale_count: int, total: float, total_formatted: string, affects_cash_drawer: bool}>
     */
    public function getPaymentTotalsAttribute(): array
    {
        $sales = $this->sales()->with('payments')->notVoided()->get(['id', 'total', 'refunded_amount']);

        $grouped = [];
        foreach ($sales as $sale) {
            $total = (float) $sale->total;
            foreach ($sale->payments as $payment) {
                $code = $payment->method_code;
                $grouped[$code] ??= [
                    'code' => $code,
                    'name' => $payment->method_name,
                    'sale_count' => 0,
                    'total' => 0.0,
                    'affects_cash_drawer' => $code === Sale::PAYMENT_CASH,
                ];
                $amount = (float) $payment->amount;
                $refundShare = $total > 0 ? (float) $sale->refunded_amount * $amount / $total : 0.0;
                $grouped[$code]['sale_count']++;
                $grouped[$code]['total'] += max(0, $amount - $refundShare);
            }
        }

        return array_values(collect($grouped)
            ->sortBy(fn (array $row): string => $row['affects_cash_drawer'] ? '0'.$row['name'] : '1'.$row['name'])
            ->map(fn (array $row): array => [...$row, 'total_formatted' => self::formatRupiah($row['total'])])
            ->all());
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

    /** The stored counted balance and difference of these Shifts are placeholders, not a count. */
    public function isCashUncounted(): bool
    {
        return in_array($this->close_method, [self::CLOSE_FORCE_STOPPED, self::CLOSE_ACCESS_REVOKED], true);
    }

    public function getClosingCountedBalanceFormattedAttribute(): ?string
    {
        if ($this->closing_counted_balance === null) {
            return null;
        }

        return $this->isCashUncounted() ? 'Tidak dihitung' : self::formatRupiah($this->closing_counted_balance);
    }

    /** Signed like the Z-Report: "+Rp 5.000" over, "-Rp 5.000" short. */
    public function getDifferenceFormattedAttribute(): ?string
    {
        if ($this->status === self::STATUS_OPEN || $this->difference === null) {
            return null;
        }
        if ($this->isCashUncounted()) {
            return 'Tidak dihitung';
        }

        $rounded = (int) round((float) $this->difference);
        $amount = self::formatRupiah(abs($rounded));

        return match (true) {
            $rounded > 0 => '+'.$amount,
            $rounded < 0 => '-'.$amount,
            default => $amount,
        };
    }

    /** "short", "over", "even", or "uncounted"; null until the Shift is closed. */
    public function getDifferenceStatusAttribute(): ?string
    {
        if ($this->status === self::STATUS_OPEN || $this->difference === null) {
            return null;
        }
        if ($this->isCashUncounted()) {
            return 'uncounted';
        }

        $rounded = (int) round((float) $this->difference);

        return match (true) {
            $rounded > 0 => 'over',
            $rounded < 0 => 'short',
            default => 'even',
        };
    }

    public function getOpenedAtFormattedAttribute(): string
    {
        return $this->formatLocalTime('opened_at') ?? '';
    }

    public function getClosedAtFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('closed_at');
    }

    public function getOpenedDateFormattedAttribute(): string
    {
        return $this->formatLocalTime('opened_at', 'd M Y', false) ?? '';
    }

    public function getOpenedTimeFormattedAttribute(): string
    {
        return $this->formatLocalTime('opened_at', 'H:i', false) ?? '';
    }

    public function getClosedDateFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('closed_at', 'd M Y', false);
    }

    public function getClosedTimeFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('closed_at', 'H:i', false);
    }

    public function getReportUrlAttribute(): string
    {
        return route('shifts.show', $this);
    }

    public function getCashReportUrlAttribute(): string
    {
        return route('shifts.show', [$this, 'tab' => 'cash']);
    }

    public static function formatRupiah(float|string|null $amount): string
    {
        return 'Rp '.number_format((float) ($amount ?? 0), 0, ',', '.');
    }
}
