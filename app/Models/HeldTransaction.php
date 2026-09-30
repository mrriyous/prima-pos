<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'business_id', 'location_id', 'pos_machine_id', 'cashier_shift_id', 'held_by_user_id', 'recalled_by_user_id', 'client_hold_id',
    'status', 'cart_state', 'item_count', 'total', 'held_at', 'recalled_at',
])]
class HeldTransaction extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const STATUS_HELD = 'held';

    public const STATUS_RECALLED = 'recalled';

    protected function casts(): array
    {
        return [
            'cart_state' => 'array',
            'total' => 'decimal:2',
            'held_at' => 'datetime',
            'recalled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<PosMachine, $this> */
    public function posMachine(): BelongsTo
    {
        return $this->belongsTo(PosMachine::class);
    }

    /** @return BelongsTo<CashierShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    /** @return BelongsTo<User, $this> */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recalledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recalled_by_user_id');
    }
}
