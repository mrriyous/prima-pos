<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int $id @property string $transaction_number @property string $type @property \Illuminate\Support\Carbon $occurred_at @property string|null $notes @property \Illuminate\Database\Eloquent\Collection<int, InventoryTransactionLine> $lines */
#[Fillable(['business_id', 'transaction_number', 'type', 'source_location_id', 'destination_location_id', 'reference_type', 'reference_id', 'user_id', 'occurred_at', 'notes'])]
class InventoryTransaction extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<InventoryTransactionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryTransactionLine::class);
    }

    /** @return MorphTo<Model, $this> */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
