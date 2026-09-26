<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $code
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $receipt_footer
 * @property int $timezone_offset
 * @property bool $is_active
 * @property int $users_count
 * @property int $pos_machines_count
 */
#[Fillable([
    'business_id', 'name', 'code', 'address', 'phone', 'receipt_footer',
    'timezone_offset', 'is_active',
])]
class Location extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['timezone_offset' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<PosMachine, $this> */
    public function posMachines(): HasMany
    {
        return $this->hasMany(PosMachine::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
