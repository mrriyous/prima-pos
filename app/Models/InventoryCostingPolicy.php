<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['business_id', 'method', 'effective_at', 'ended_at', 'created_by'])]
class InventoryCostingPolicy extends Model
{
    use AppActivityLog, BelongsToBusiness, HasTimezoneConversion, SoftDeletes;

    public const METHODS = ['mav', 'fifo'];

    protected function casts(): array
    {
        return ['effective_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function getMethodLabelAttribute(): string
    {
        return $this->method === 'fifo' ? 'FIFO' : 'Rata-rata Bergerak (MAV)';
    }

    public function getEffectiveAtLabelAttribute(): string
    {
        return (string) $this->formatLocalTime('effective_at', 'd M Y H:i', false);
    }

    /** @param Builder<static> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('ended_at')->orderByDesc('id');
    }

    /** @param Builder<static> $query */
    public function scopeRecent(Builder $query): void
    {
        $query->orderByDesc('id')->limit(20);
    }
}
