<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\LogOptions;

/**
 * @property int $id
 * @property int|null $business_id
 * @property int|null $location_id
 * @property string $name
 * @property string $code
 * @property bool $is_active
 * @property bool $assigned_users_only
 * @property string|null $supervisor_pin_hash
 * @property string|null $supervisor_pin_salt
 * @property Carbon|null $supervisor_pin_changed_at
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
 * @property CashierShift|null $openShift
 * @property-read string $access_summary
 * @property-read bool $has_supervisor_pin
 * @property-read bool $has_device_token
 * @property-read string $device_token_label
 * @property-read string|null $device_connection_label
 * @property-read string|null $device_validity_label
 */
#[Fillable(['business_id', 'location_id', 'name', 'code', 'is_active', 'assigned_users_only', 'supervisor_pin_hash', 'supervisor_pin_salt', 'supervisor_pin_changed_at', 'device_token_hash', 'device_token_hint', 'device_installation_hash', 'device_token_rotated_at', 'device_token_expires_at', 'device_assigned_at', 'device_last_used_at'])]
#[Hidden(['device_token_hash', 'supervisor_pin_hash', 'supervisor_pin_salt'])]
class PosMachine extends Model
{
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasTimezoneConversion, SoftDeletes;

    public const SUPERVISOR_PIN_ALGORITHM = 'hmac-sha256';

    public const DEVICE_TOKEN_LENGTH = 8;

    /** Uppercase letters and digits without look-alikes (0/O, 1/I/L) so staff can type the token reliably. */
    public const DEVICE_TOKEN_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const DEVICE_TOKEN_HINT_LENGTH = 4;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'assigned_users_only' => 'boolean',
            'supervisor_pin_changed_at' => 'datetime',
            'device_token_rotated_at' => 'datetime',
            'device_token_expires_at' => 'datetime',
            'device_assigned_at' => 'datetime',
            'device_last_used_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['supervisor_pin_hash', 'supervisor_pin_salt', 'device_token_hash'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** @return HasMany<CashierShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    /** @return HasOne<CashierShift, $this> */
    public function openShift(): HasOne
    {
        return $this->hasOne(CashierShift::class)->where('status', CashierShift::STATUS_OPEN);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('code', 'like', $like));
    }

    /** @param  Builder<static>  $query */
    public function scopeAtLocation(Builder $query, ?int $locationId): void
    {
        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }
    }

    /**
     * @param  Builder<static>  $query
     * @param  array<int, int>  $locationIds
     */
    public function scopeAtLocations(Builder $query, array $locationIds): void
    {
        $query->whereIn('location_id', $locationIds);
    }

    public function getOptionLabelAttribute(): string
    {
        return "{$this->name} · {$this->code}";
    }

    public function getAccessSummaryAttribute(): string
    {
        if (! $this->assigned_users_only) {
            return 'Semua kasir di lokasi';
        }

        $names = $this->users->sortBy('name')->pluck('name')->implode(', ');

        return $names !== '' ? $names : 'Belum ada kasir';
    }

    public function getHasSupervisorPinAttribute(): bool
    {
        return filled($this->supervisor_pin_hash) && filled($this->supervisor_pin_salt);
    }

    /**
     * Lets the cashier app check the PIN offline without the plain PIN leaving the server.
     *
     * @return array{algorithm: string, salt: string, hash: string}|null
     */
    public function supervisorPinVerifier(): ?array
    {
        if (! $this->has_supervisor_pin) {
            return null;
        }

        return [
            'algorithm' => self::SUPERVISOR_PIN_ALGORITHM,
            'salt' => (string) $this->supervisor_pin_salt,
            'hash' => (string) $this->supervisor_pin_hash,
        ];
    }

    /**
     * Short tokens are typed by staff, so their case is ignored. Legacy `ppd_` tokens
     * are longer and stay case-sensitive so already paired devices keep working.
     */
    public static function hashDeviceToken(string $token): string
    {
        $token = trim($token);
        if (strlen($token) === self::DEVICE_TOKEN_LENGTH) {
            $token = strtoupper($token);
        }

        return hash('sha256', $token);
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

        return $status;
    }

    public function allowsUser(User $user): bool
    {
        if (! $this->assigned_users_only) {
            return true;
        }

        return $this->users()->whereKey($user->id)->exists();
    }

    /** The store this machine sells for; the cashier app cannot run without one. */
    public function assignedLocation(): Location
    {
        if (! $this->location instanceof Location) {
            throw ValidationException::withMessages([
                'pos_machine' => 'Mesin POS belum terikat ke lokasi.',
            ]);
        }

        return $this->location;
    }

    /**
     * Offline receipts are numbered STORE + MACHINE + yymmdd + sequence, so two
     * machines never issue the same number while disconnected.
     */
    public function invoicePrefix(string $localDate): string
    {
        $store = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($this->assignedLocation()->code))) ?? '';
        $machine = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($this->code))) ?? '';
        if ($store === '' || $machine === '') {
            throw ValidationException::withMessages([
                'invoice_number' => 'Kode lokasi atau mesin POS tidak dapat dipakai untuk nomor struk.',
            ]);
        }

        return $store.$machine.Carbon::createFromFormat('Y-m-d', $localDate)->format('ymd');
    }
}
