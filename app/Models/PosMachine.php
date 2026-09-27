<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
 * @property bool $assigned_users_only
 * @property string|null $device_token_hash
 * @property string|null $device_token_hint
 * @property string|null $device_installation_hash
 * @property Carbon|null $device_token_rotated_at
 * @property Carbon|null $device_token_expires_at
 * @property Carbon|null $device_assigned_at
 * @property Carbon|null $device_last_used_at
 * @property Business|null $business
 * @property Location|null $location
 * @property Collection<int, User> $users
 * @property-read string $access_summary
 * @property-read bool $has_device_token
 * @property-read string $device_token_label
 * @property-read string|null $device_connection_label
 * @property-read string|null $device_validity_label
 */
#[Fillable(['business_id', 'location_id', 'name', 'code', 'is_active', 'assigned_users_only', 'device_token_hash', 'device_token_hint', 'device_installation_hash', 'device_token_rotated_at', 'device_token_expires_at', 'device_assigned_at', 'device_last_used_at'])]
#[Hidden(['device_token_hash'])]
class PosMachine extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'assigned_users_only' => 'boolean',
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

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function getAccessSummaryAttribute(): string
    {
        if (! $this->assigned_users_only) {
            return 'Semua kasir di lokasi';
        }

        $names = $this->users->sortBy('name')->pluck('name')->implode(', ');

        return $names !== '' ? $names : 'Belum ada kasir';
    }

    public function getHasDeviceTokenAttribute(): bool
    {
        return filled($this->device_token_hash);
    }

    public function getDeviceTokenLabelAttribute(): string
    {
        return $this->has_device_token ? 'Token ••••'.$this->device_token_hint : 'Belum ada token';
    }

    public function getDeviceConnectionLabelAttribute(): ?string
    {
        if (! $this->has_device_token) {
            return null;
        }

        $lastUsedAt = $this->formatLocalTime('device_last_used_at', 'd M Y, H:i');

        return $lastUsedAt ? "Terhubung {$lastUsedAt}" : 'Belum pernah terhubung';
    }

    public function getDeviceValidityLabelAttribute(): ?string
    {
        if (! $this->has_device_token) {
            return null;
        }

        $status = filled($this->device_installation_hash) ? 'Sudah terhubung' : 'Belum digunakan';
        $expiresAt = $this->formatLocalTime('device_token_expires_at', 'd M Y, H:i');

        return $expiresAt ? "{$status} · berlaku sampai {$expiresAt}" : $status;
    }

    public function allowsUser(User $user): bool
    {
        if (! $this->assigned_users_only) {
            return true;
        }

        return $this->users()->whereKey($user->id)->exists();
    }
}
