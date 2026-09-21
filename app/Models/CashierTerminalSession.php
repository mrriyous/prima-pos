<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ephemeral login occupancy for a cashier on one POS machine.
 * Not soft-deleted: rows are removed when the session is claimed, released, or kicked.
 *
 * @property int $id
 * @property int $user_id
 * @property int $pos_machine_id
 * @property string $session_id
 */
#[Fillable(['user_id', 'pos_machine_id', 'session_id'])]
class CashierTerminalSession extends Model
{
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
