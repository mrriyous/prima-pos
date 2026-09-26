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
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
 * @property int $open_shifts_count
 * @property Business|null $business
 * @property Location|null $location
 */
#[Fillable(['business_id', 'location_id', 'name', 'username', 'email', 'role', 'is_active', 'phone', 'avatar', 'address', 'city', 'post_code', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AppActivityLog, BelongsToBusiness, BelongsToLocation, HasFactory, HasTimezoneConversion, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /** @var list<string> */
    protected $appends = ['avatar_url'];

    public const ROLE_CASHIER = 'cashier';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_ADMIN = 'admin';

    public function canManageSaleReturns(): bool
    {
        return Access::allows($this, Access::MANAGE_RETURNS);
    }

    public function getRoleLabelAttribute(): string
    {
        return Access::roleLabel($this->role);
    }

    /** @return HasMany<CashierShift, $this> */
    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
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
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
