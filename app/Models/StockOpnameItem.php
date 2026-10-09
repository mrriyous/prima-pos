<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['stock_opname_location_id', 'product_id', 'base_unit_id', 'unit_conversions', 'system_qty_snapshot', 'status'])]
class StockOpnameItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COUNTED = 'counted';

    public const STATUS_EXCLUDED = 'excluded';

    protected function casts(): array
    {
        return ['unit_conversions' => 'array', 'system_qty_snapshot' => 'decimal:4'];
    }

    public function locationRun(): BelongsTo
    {
        return $this->belongsTo(StockOpnameLocation::class, 'stock_opname_location_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'base_unit_id')->withTrashed();
    }

    public function assignmentItems(): HasMany
    {
        return $this->hasMany(StockOpnameAssignmentItem::class);
    }
}
