<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['stock_opname_location_id', 'cashier_id', 'round_number', 'status', 'started_at', 'submitted_at', 'superseded_at'])]
class StockOpnameAssignment extends Model
{
    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_SUPERSEDED = 'superseded';

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'submitted_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ASSIGNED => 'Belum Dimulai',
            self::STATUS_IN_PROGRESS => 'Sedang Dihitung',
            self::STATUS_SUBMITTED => 'Sudah Dikirim',
            self::STATUS_SUPERSEDED => 'Digantikan',
            default => $this->status,
        };
    }

    public function canBeReassigned(): bool
    {
        return in_array($this->status, [self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS], true);
    }

    public function locationRun(): BelongsTo
    {
        return $this->belongsTo(StockOpnameLocation::class, 'stock_opname_location_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameAssignmentItem::class, 'assignment_id');
    }
}
