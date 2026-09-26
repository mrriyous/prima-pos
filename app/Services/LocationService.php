<?php

namespace App\Services;

use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationService
{
    /** @param array{name: string, code: string, address?: string|null, phone?: string|null} $data */
    public function create(User $actor, array $data): Location
    {
        return DB::transaction(function () use ($actor, $data): Location {
            $location = Location::create([
                'business_id' => $actor->business_id,
                ...$data,
                'timezone_offset' => (int) config('pos.display_timezone_offset', 420),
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

    /** @param array{name: string, code: string, address?: string|null, phone?: string|null} $data */
    public function update(User $actor, Location $location, array $data): Location
    {
        return DB::transaction(function () use ($actor, $location, $data): Location {
            $locked = Location::query()->lockForUpdate()->findOrFail($location->id);
            $locked->update($data);
            InventoryLocation::query()->where('location_id', $locked->id)->update([
                'name' => $locked->name,
                'code' => $locked->code,
            ]);
            activity()->performedOn($locked)->causedBy($actor)->log('Lokasi diperbarui');

            return $locked;
        });
    }

    public function archive(User $actor, Location $location): void
    {
        DB::transaction(function () use ($actor, $location): void {
            $locked = Location::query()->lockForUpdate()->findOrFail($location->id);
            if ($locked->posMachines()->exists() || $locked->users()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'location' => 'Pindahkan staf dan hapus Mesin POS aktif dari lokasi ini terlebih dahulu.',
                ]);
            }
            InventoryLocation::query()->where('location_id', $locked->id)->update(['is_active' => false]);
            activity()->performedOn($locked)->causedBy($actor)->log('Lokasi diarsipkan');
            $locked->delete();
        });
    }
}
