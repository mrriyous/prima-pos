<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['assignment_id', 'stock_opname_item_id', 'count_status', 'counted_base_qty', 'counted_by', 'counted_at', 'exclusion_reason', 'version'])]
class StockOpnameAssignmentItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COUNTED = 'counted';

    public const STATUS_EXCLUDED = 'excluded';

    protected function casts(): array
    {
        return ['counted_base_qty' => 'decimal:4', 'counted_at' => 'datetime'];
    }

    public static function countStatusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Belum Dihitung',
            self::STATUS_COUNTED => 'Sudah Dihitung',
            self::STATUS_EXCLUDED => 'Dikecualikan',
            default => $status,
        };
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(StockOpnameAssignment::class, 'assignment_id');
    }

    public function opnameItem(): BelongsTo
    {
        return $this->belongsTo(StockOpnameItem::class, 'stock_opname_item_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by')->withTrashed();
    }
}
