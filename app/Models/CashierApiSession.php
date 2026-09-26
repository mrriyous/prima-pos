<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $pos_machine_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 * @property User $cashier
 */
#[Fillable(['business_id', 'location_id', 'user_id', 'pos_machine_id', 'token_hash', 'expires_at', 'last_used_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
class CashierApiSession extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, SoftDeletes;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<PosMachine, $this> */
    public function posMachine(): BelongsTo
    {
        return $this->belongsTo(PosMachine::class);
    }
}
