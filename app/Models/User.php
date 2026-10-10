<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Access;
use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\BelongsToLocation;
use App\Traits\HasTimezoneConversion;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property int|null $business_id
 * @property int|null $location_id
 * @property bool $assigned_to_all_locations
 * @property string $name
 * @property string $username
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $phone
 * @property Carbon|null $date_of_birth
 * @property string|null $gender
 * @property string|null $avatar
 * @property string|null $address
 * @property string|null $city
 * @property string|null $post_code
 * @property int $open_shifts_count
 * @property Business|null $business
 * @property Location|null $location
 * @property Collection<int, Location> $locations
 */
#[Fillable(['business_id', 'location_id', 'assigned_to_all_locations', 'name', 'username', 'email', 'role', 'is_active', 'phone', 'date_of_birth', 'gender', 'avatar', 'address', 'city', 'post_code', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasFactory, HasTimezoneConversion, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /** @var list<string> */
    protected $appends = ['avatar_url', 'initials', 'role_label'];

    public const ROLE_CASHIER = 'cashier';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_ADMIN = 'admin';

    public const GENDER_MALE = 'male';

    public const GENDER_FEMALE = 'female';

    public function canManageSaleReturns(): bool
    {
        return Access::allows($this, Access::MANAGE_RETURNS);
    }

    public function getRoleLabelAttribute(): string
    {
        return Access::roleLabel($this->role);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    public function getInitialsAttribute(): string
    {
        $name = trim((string) $this->name);
        if ($name === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || $parts === []) {
            return '';
        }

        $first = mb_substr($parts[0], 0, 1, 'UTF-8');
        if (count($parts) === 1) {
            return mb_strtoupper($first, 'UTF-8');
        }

        $last = mb_substr($parts[array_key_last($parts)], 0, 1, 'UTF-8');

        return mb_strtoupper($first.$last, 'UTF-8');
    }

    /** @return HasMany<CashierShift, $this> */
    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withTimestamps();
    }

    /** @return BelongsToMany<PosMachine, $this> */
    public function posMachines(): BelongsToMany
    {
        return $this->belongsToMany(PosMachine::class)->withTimestamps();
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('username', 'like', $like)
            ->orWhere('email', 'like', $like));
    }

    /** @param  Builder<static>  $query */
    public function scopeWithUsername(Builder $query, string $username): void
    {
        $query->whereRaw('LOWER(username) = ?', [mb_strtolower($username)]);
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<static>  $query */
    public function scopeWithRole(Builder $query, ?string $role): void
    {
        if ($role !== null) {
            $query->where('role', $role);
        }
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $status  "active", "inactive", or null for everyone.
     */
    public function scopeWithStatus(Builder $query, ?string $status): void
    {
        if ($status !== null) {
            $query->where('is_active', $status === 'active');
        }
    }

    /**
     * Admins, then managers, then cashiers, each alphabetically.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOrderByRole(Builder $query): void
    {
        $query->orderByRaw("case role when 'admin' then 1 when 'manager' then 2 else 3 end")->orderBy('name');
    }

    /** @param  Builder<static>  $query */
    public function scopeWithOpenShiftCount(Builder $query): void
    {
        $query->withCount(['cashierShifts as open_shifts_count' => fn (Builder $shifts) => $shifts->where('status', CashierShift::STATUS_OPEN)]);
    }

    public function coversAllLocations(): bool
    {
        return $this->role === self::ROLE_ADMIN || $this->assigned_to_all_locations;
    }

    /** @return Collection<int, Location> */
    public function accessibleLocations(): Collection
    {
        $query = $this->coversAllLocations()
            ? Location::query()->where('business_id', $this->business_id)
            : $this->locations();

        return $query->where('locations.is_active', true)->orderBy('locations.name')->get();
    }

    /**
     * Outlets a document form may target. Staff limited to some outlets only see
     * records of their active outlet, so they may only post there.
     *
     * @return Collection<int, Location>
     */
    public function postableLocations(): Collection
    {
        $locations = $this->accessibleLocations();

        return $this->coversAllLocations()
            ? $locations
            : $locations->where('id', $this->location_id)->values();
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? Storage::disk('public')->url($this->avatar) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth' => 'date:Y-m-d',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'assigned_to_all_locations' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
