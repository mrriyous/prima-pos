<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property bool $is_active
 * @property string|null $device_token_hash
 * @property string|null $device_token_hint
 * @property Carbon|null $device_token_rotated_at
 * @property Carbon|null $device_last_used_at
 */
#[Fillable(['name', 'code', 'is_active', 'device_token_hash', 'device_token_hint', 'device_token_rotated_at', 'device_last_used_at'])]
#[Hidden(['device_token_hash'])]
class PosMachine extends Model
{
    use AppActivityLog, HasTimezoneConversion, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'device_token_rotated_at' => 'datetime',
            'device_last_used_at' => 'datetime',
        ];
    }

    /** @return HasMany<CashierShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }
}
