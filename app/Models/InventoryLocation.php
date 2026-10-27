<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $business_id
 * @property int|null $location_id
 * @property string $name
 */
#[Fillable(['business_id', 'location_id', 'name', 'code', 'type', 'branch_id', 'is_default', 'is_active'])]
class InventoryLocation extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, SoftDeletes;

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<InventoryBalance, $this> */
    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    /** The active stock location a store sells from; null when no store is selected. */
    public static function defaultIdFor(?int $locationId): ?int
    {
        if ($locationId === null) {
            return null;
        }

        return self::query()
            ->where('location_id', $locationId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');
    }
}
