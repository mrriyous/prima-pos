<?php

namespace App\Services\Staff;

use App\Models\Location;
use App\Models\Scopes\LocationScope;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @phpstan-type StaffData array{
 *     name: string, username: string, email: string|null, phone: string|null, date_of_birth: string|null,
 *     gender: string|null, address: string|null, city: string|null, post_code: string|null,
 *     avatar: UploadedFile|null, remove_avatar: bool, role: string, location_ids: list<int>,
 *     is_active: bool, password: string|null
 * }
 */
class StaffService
{
    /** @param StaffData $data */
    public function create(User $actor, array $data): User
    {
        return $this->withAvatarUpload($actor, $data['avatar'], function (?string $avatarPath) use ($actor, $data): User {
            $assignment = $this->locationAssignment($actor, null, $data['role'], $data['location_ids']);
            $user = User::create([
                ...$this->profileAttributes($data),
                'business_id' => $actor->business_id,
                'location_id' => $assignment['location_id'],
                'assigned_to_all_locations' => $assignment['assigned_to_all_locations'],
                'role' => $data['role'],
                'is_active' => $data['is_active'],
                'avatar' => $avatarPath,
                'password' => (string) $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->locations()->sync($assignment['location_ids']);

            activity()->performedOn($user)->causedBy($actor)->withProperties([
                'role' => $user->role,
                'location_ids' => $assignment['location_ids'],
            ])->log('Akun staf dibuat');

            return $user;
        });
    }

    /** @param StaffData $data */
    public function update(User $actor, User $user, array $data): User
    {
        $previousAvatar = null;

        $updated = $this->withAvatarUpload($actor, $data['avatar'], function (?string $avatarPath) use ($actor, $user, $data, &$previousAvatar): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($actor->is($lockedUser) && ($data['role'] !== $lockedUser->role || ! $data['is_active'])) {
                throw ValidationException::withMessages([
                    'role' => 'Gunakan admin lain untuk mengubah peran atau menonaktifkan akun Anda.',
                ]);
            }
            $this->guardAdminAvailability($lockedUser, $data['role'], $data['is_active']);

            $assignment = $this->locationAssignment($actor, $lockedUser, $data['role'], $data['location_ids']);
            $passwordChanged = filled($data['password']);
            $this->revokeCashierIfNeeded($actor, $lockedUser, $data, $assignment['location_id'], $passwordChanged);

            $attributes = [
                ...$this->profileAttributes($data),
                'role' => $data['role'],
                'location_id' => $assignment['location_id'],
                'assigned_to_all_locations' => $assignment['assigned_to_all_locations'],
                'is_active' => $data['is_active'],
            ];
            if ($avatarPath !== null || $data['remove_avatar']) {
                $previousAvatar = $lockedUser->avatar;
                $attributes['avatar'] = $avatarPath;
            }
            if ($passwordChanged) {
                $attributes['password'] = (string) $data['password'];
            }
            $lockedUser->update($attributes);
            $lockedUser->locations()->sync($assignment['location_ids']);
            $this->pruneMachineAssignments($lockedUser);

            activity()->performedOn($lockedUser)->causedBy($actor)->withProperties([
                'role' => $lockedUser->role,
                'is_active' => $lockedUser->is_active,
                'location_ids' => $assignment['location_ids'],
                'password_changed' => $passwordChanged,
            ])->log('Akses staf diperbarui');

            return $lockedUser;
        });

        if ($previousAvatar !== null) {
            Storage::disk('public')->delete($previousAvatar);
        }

        return $updated;
    }

    public function delete(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($actor->is($lockedUser)) {
                throw ValidationException::withMessages(['user' => 'Akun yang sedang digunakan tidak dapat dihapus.']);
            }
            $this->guardAdminAvailability($lockedUser, User::ROLE_CASHIER, false);
            if ($lockedUser->role === User::ROLE_CASHIER) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $lockedUser,
                    'Akun kasir dihapus oleh admin.',
                    $actor,
                );
            }

            activity()->performedOn($lockedUser)->causedBy($actor)->log('Akun staf dihapus');
            $lockedUser->delete();
        });
    }

    public function switchActiveLocation(User $user, int $locationId): Location
    {
        $location = $user->accessibleLocations()->firstWhere('id', $locationId);
        if (! $location instanceof Location) {
            throw ValidationException::withMessages(['location_id' => 'Anda tidak memiliki akses ke lokasi ini.']);
        }

        if ($user->location_id !== $location->id) {
            $user->forceFill(['location_id' => $location->id])->save();
            activity()->performedOn($user)->causedBy($user)->withProperties([
                'location_id' => $location->id,
            ])->log('Lokasi aktif diganti');
        }

        return $location;
    }

    /**
     * Stores the upload before the transaction and removes it again if the transaction fails,
     * so a rolled-back save never leaves an orphaned file or a row pointing at a missing one.
     *
     * @param  Closure(string|null): User  $callback
     */
    private function withAvatarUpload(User $actor, ?UploadedFile $avatar, Closure $callback): User
    {
        $avatarPath = $avatar?->store('avatars/'.$actor->business_id, 'public');
        if ($avatarPath === false) {
            throw ValidationException::withMessages(['avatar' => 'Foto profil gagal diunggah. Silakan coba lagi.']);
        }

        try {
            return DB::transaction(fn (): User => $callback($avatarPath));
        } catch (Throwable $exception) {
            if ($avatarPath !== null) {
                Storage::disk('public')->delete($avatarPath);
            }

            throw $exception;
        }
    }

    /**
     * @param  StaffData  $data
     * @return array<string, string|null>
     */
    private function profileAttributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $this->normalizedEmail($data['email']),
            'phone' => $this->trimmed($data['phone']),
            'date_of_birth' => $data['date_of_birth'],
            'gender' => $data['gender'],
            'address' => $this->trimmed($data['address']),
            'city' => $this->trimmed($data['city']),
            'post_code' => $this->trimmed($data['post_code']),
        ];
    }

    /** @param StaffData $data */
    private function revokeCashierIfNeeded(User $actor, User $cashier, array $data, ?int $newLocationId, bool $passwordChanged): void
    {
        if ($cashier->role !== User::ROLE_CASHIER) {
            return;
        }

        $accessChanged = ! $data['is_active']
            || $data['role'] !== User::ROLE_CASHIER
            || $cashier->location_id !== $newLocationId;
        if (! $accessChanged && ! $passwordChanged) {
            return;
        }

        app(AuthenticationRevocationService::class)->revokeCashier(
            $cashier,
            $accessChanged ? 'Akses kasir diubah oleh admin.' : 'Kata sandi kasir diubah oleh admin.',
            $actor,
        );
    }

    /**
     * Admins always cover every location, including ones added later. Cashiers work at exactly one
     * location; managers may cover several and switch between them. location_id is the active location.
     *
     * @param  list<int>  $locationIds
     * @return array{location_id: int|null, assigned_to_all_locations: bool, location_ids: list<int>}
     */
    private function locationAssignment(User $actor, ?User $staff, string $role, array $locationIds): array
    {
        if ($role === User::ROLE_ADMIN) {
            return [
                'location_id' => $staff?->location_id ?? $actor->location_id,
                'assigned_to_all_locations' => true,
                'location_ids' => [],
            ];
        }

        $locationIds = array_values(array_unique($locationIds));
        if ($locationIds === []) {
            throw ValidationException::withMessages(['location_ids' => 'Pilih lokasi tempat staf bertugas.']);
        }
        if ($role === User::ROLE_CASHIER && count($locationIds) > 1) {
            throw ValidationException::withMessages(['location_ids' => 'Kasir hanya dapat ditempatkan di satu lokasi.']);
        }

        $currentLocationId = $staff?->location_id;

        return [
            'location_id' => in_array($currentLocationId, $locationIds, true) ? $currentLocationId : $locationIds[0],
            'assigned_to_all_locations' => false,
            'location_ids' => $locationIds,
        ];
    }

    /**
     * Machine assignments only apply to a cashier at the machine's location. Dropping stale rows keeps
     * access from silently returning if the cashier is later moved back.
     */
    private function pruneMachineAssignments(User $user): void
    {
        $staleMachines = $user->posMachines()->withoutGlobalScope(LocationScope::class);
        if ($user->role === User::ROLE_CASHIER) {
            $staleMachines->where('pos_machines.location_id', '!=', $user->location_id);
        }

        $user->posMachines()->detach($staleMachines->pluck('pos_machines.id')->all());
    }

    private function normalizedEmail(?string $email): ?string
    {
        $normalized = str($email ?? '')->trim()->lower()->toString();

        return $normalized === '' ? null : $normalized;
    }

    private function trimmed(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function guardAdminAvailability(User $user, string $newRole, bool $isActive): void
    {
        if ($user->role !== User::ROLE_ADMIN || ($newRole === User::ROLE_ADMIN && $isActive)) {
            return;
        }

        $otherAdmins = User::query()
            ->whereKeyNot($user->id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->lockForUpdate()
            ->exists();
        if (! $otherAdmins) {
            throw ValidationException::withMessages(['role' => 'Toko harus tetap memiliki setidaknya satu admin aktif.']);
        }
    }
}
