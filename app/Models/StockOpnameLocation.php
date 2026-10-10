<?php

namespace App\Models;

use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['stock_opname_id', 'location_id', 'inventory_location_id', 'status', 'snapshot_at', 'approved_by', 'approved_at', 'posted_at', 'cancelled_at'])]
class StockOpnameLocation extends Model
{
    use HasTimezoneConversion;

    public const STATUS_READY = 'ready';

    public const STATUS_COUNTING = 'counting';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['snapshot_at' => 'datetime', 'approved_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_READY => 'Siap Dihitung',
            self::STATUS_COUNTING => 'Sedang Dihitung',
            self::STATUS_PENDING_REVIEW => 'Menunggu Review',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => $this->status,
        };
    }

    public function getPostedAtLabelAttribute(): ?string
    {
        return $this->formatLocalTime('posted_at', 'd/m/Y H:i', false);
    }

    public function stockOpname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class);
    }

    public function storeLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id')->withTrashed();
    }

    public function inventoryLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class)->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(StockOpnameAssignment::class);
    }
}
