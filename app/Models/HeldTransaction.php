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
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $status
 * @property int $item_count
 * @property string $total
 * @property array<string, mixed>|null $cart_state
 * @property Carbon|null $held_at
 * @property User|null $heldBy
 */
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

    /**
     * Up to three product names from the held cart, for the recall list.
     *
     * @return array<int, string>
     */
    public function getItemNamesAttribute(): array
    {
        $items = $this->cart_state['items'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        return collect($items)
            ->map(function (mixed $item): ?string {
                if (! is_array($item)) {
                    return null;
                }
                $product = $item['product'] ?? null;
                if (is_array($product) && filled($product['name'] ?? null)) {
                    return trim((string) $product['name']);
                }
                if (filled($item['name'] ?? null)) {
                    return trim((string) $item['name']);
                }

                return null;
            })
            ->filter()
            ->take(3)
            ->values()
            ->all();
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
