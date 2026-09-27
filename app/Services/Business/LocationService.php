<?php

namespace App\Services\Business;

use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\User;
use App\Support\LocationOpeningHours;
use App\Support\StoreTimezone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationService
{
    /** @param array{name: string, code: string, address?: string|null, phone?: string|null, timezone?: string|null} $data */
    public function create(User $actor, array $data): Location
    {
        return DB::transaction(function () use ($actor, $data): Location {
            $location = Location::create([
                'business_id' => $actor->business_id,
                ...$this->attributes($data, true),
                'is_active' => true,
            ]);
            InventoryLocation::create([
                'business_id' => $actor->business_id,
                'location_id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'type' => 'store',
                'is_default' => false,
                'is_active' => true,
            ]);
            activity()->performedOn($location)->causedBy($actor)->log('Lokasi dibuat');

            return $location;
        });
    }

    /** @param array{name: string, code: string, address?: string|null, phone?: string|null, timezone?: string|null} $data */
    public function update(User $actor, Location $location, array $data): Location
    {
        return DB::transaction(function () use ($actor, $location, $data): Location {
            $locked = Location::query()->lockForUpdate()->findOrFail($location->id);
            if (array_key_exists('is_active', $data) && ! filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)) {
                $hasAnotherActiveLocation = Location::query()
                    ->whereKeyNot($locked->id)
                    ->where('is_active', true)
                    ->exists();
                if (! $hasAnotherActiveLocation) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Minimal satu lokasi harus tetap aktif.',
                    ]);
                }
            }
            $locked->update($this->attributes($data, false));
            if (array_key_exists('is_active', $data)) {
                InventoryLocation::query()->where('location_id', $locked->id)->update([
                    'is_active' => $locked->is_active,
                ]);
            }
            InventoryLocation::query()->where('location_id', $locked->id)->update([
                'name' => $locked->name,
                'code' => $locked->code,
            ]);
            activity()->performedOn($locked)->causedBy($actor)->log('Lokasi diperbarui');

            return $locked;
        });
    }

    public function delete(User $actor, Location $location): void
    {
        DB::transaction(function () use ($actor, $location): void {
            $locked = Location::query()->lockForUpdate()->findOrFail($location->id);
            if ($locked->posMachines()->exists() || $locked->users()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'location' => 'Pindahkan staf dan hapus Mesin POS aktif dari lokasi ini terlebih dahulu.',
                ]);
            }
            InventoryLocation::query()->where('location_id', $locked->id)->update(['is_active' => false]);
            activity()->performedOn($locked)->causedBy($actor)->log('Lokasi dihapus');
            $locked->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, bool $creating): array
    {
        $timezone = StoreTimezone::matchClient(isset($data['timezone']) ? (string) $data['timezone'] : null);
        if ($timezone === null) {
            throw ValidationException::withMessages([
                'timezone' => 'Pilih zona waktu lokasi.',
            ]);
        }

        $attributes = [
            'name' => $data['name'],
            'code' => $data['code'],
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'zip_code' => $data['zip_code'] ?? null,
            'country' => $data['country'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'timezone' => $timezone,
            'timezone_offset' => StoreTimezone::offsetMinutes($timezone),
        ];

        if ($creating || array_key_exists('opening_hours', $data)) {
            $attributes['opening_hours'] = LocationOpeningHours::normalize(
                $data['opening_hours'] ?? null,
            );
        }
        if ($creating || array_key_exists('is_active', $data)) {
            $attributes['is_active'] = array_key_exists('is_active', $data)
                ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)
                : true;
        }

        return $attributes;
    }
}
