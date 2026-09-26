<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $business_id
 * @property int|null $location_id
 * @property string $name
 * @property string $code
 * @property bool $is_active
 * @property string|null $device_token_hash
 * @property string|null $device_token_hint
 * @property string|null $device_installation_hash
 * @property Carbon|null $device_token_rotated_at
 * @property Carbon|null $device_token_expires_at
 * @property Carbon|null $device_assigned_at
 * @property Carbon|null $device_last_used_at
 * @property Business|null $business
 * @property Location|null $location
 */
#[Fillable(['business_id', 'location_id', 'name', 'code', 'is_active', 'device_token_hash', 'device_token_hint', 'device_installation_hash', 'device_token_rotated_at', 'device_token_expires_at', 'device_assigned_at', 'device_last_used_at'])]
#[Hidden(['device_token_hash'])]
class PosMachine extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'device_token_rotated_at' => 'datetime',
            'device_token_expires_at' => 'datetime',
            'device_assigned_at' => 'datetime',
            'device_last_used_at' => 'datetime',
        ];
    }

    /** @return HasMany<CashierShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }
}
