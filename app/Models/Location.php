<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $code
 * @property string|null $address
 * @property string|null $city
 * @property string|null $zip_code
 * @property string|null $country
 * @property string|null $phone
 * @property string|null $email
 * @property string $timezone
 * @property int $timezone_offset
 * @property array<int, array{day: int, is_open: bool, segments: list<array{start: string, end: string}>}>|null $opening_hours
 * @property bool $is_active
 * @property int $users_count
 * @property int $pos_machines_count
 * @property-read string $address_line
 * @property-read string $initial
 * @property-read string $status_label
 * @property-read string $option_label
 */
#[Fillable([
    'business_id', 'name', 'code', 'address', 'city', 'zip_code', 'country', 'phone', 'email',
    'timezone', 'timezone_offset', 'opening_hours', 'is_active',
])]
class Location extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return [
            'timezone_offset' => 'integer',
            'opening_hours' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function formattedAddress(): string
    {
        $parts = [];

        foreach ([$this->address, $this->city, $this->zip_code, $this->country] as $part) {
            if (! is_string($part)) {
                continue;
            }

            $trimmed = trim($part);
            if ($trimmed !== '') {
                $parts[] = $trimmed;
            }
        }

        return implode(', ', $parts);
    }

    public function getAddressLineAttribute(): string
    {
        $line = $this->formattedAddress();

        return $line !== '' ? $line : '—';
    }

    public function getInitialAttribute(): string
    {
        $letter = mb_substr(trim((string) $this->name), 0, 1, 'UTF-8');

        return $letter !== '' ? mb_strtoupper($letter, 'UTF-8') : '?';
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->is_active ? 'Aktif' : 'Tidak aktif';
    }

    public function getOptionLabelAttribute(): string
    {
        return "{$this->name} · {$this->code}";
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
