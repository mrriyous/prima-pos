<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffService
{
    /** @param array{name: string, username: string, email?: string|null, role: string, location_id?: int|null, password: string} $data */
    public function create(User $actor, array $data): User
    {
        return DB::transaction(function () use ($actor, $data): User {
            $user = User::create([
                'business_id' => $actor->business_id,
                'location_id' => $data['location_id'] ?? $actor->location_id,
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $this->normalizedEmail($data['email'] ?? null),
                'role' => $data['role'],
                'is_active' => true,
                'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            activity()->performedOn($user)->causedBy($actor)->withProperties([
                'role' => $user->role,
            ])->log('Akun staf dibuat');

            return $user;
        });
    }

    /** @param array{name: string, username: string, email?: string|null, role: string, location_id?: int|null, is_active: bool} $data */
    public function update(User $actor, User $user, array $data): User
    {
        return DB::transaction(function () use ($actor, $user, $data): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($actor->is($lockedUser) && ($data['role'] !== $lockedUser->role || ! $data['is_active'])) {
                throw ValidationException::withMessages([
                    'role' => 'Gunakan admin lain untuk mengubah peran atau menonaktifkan akun Anda.',
                ]);
            }
            $this->guardAdminAvailability($lockedUser, $data['role'], $data['is_active']);
            if ($lockedUser->role === User::ROLE_CASHIER
                && (! $data['is_active'] || $data['role'] !== User::ROLE_CASHIER)) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $lockedUser,
                    'Akses kasir diubah oleh admin.',
                    $actor,
                );
            }

            $lockedUser->update([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $this->normalizedEmail($data['email'] ?? null),
                'role' => $data['role'],
                'location_id' => $data['location_id'] ?? null,
                'is_active' => $data['is_active'],
            ]);

            activity()->performedOn($lockedUser)->causedBy($actor)->withProperties([
                'role' => $lockedUser->role,
                'is_active' => $lockedUser->is_active,
            ])->log('Akses staf diperbarui');

            return $lockedUser;
        });
    }

    public function updatePassword(User $actor, User $user, string $password): User
    {
        return DB::transaction(function () use ($actor, $user, $password): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($lockedUser->role === User::ROLE_CASHIER) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $lockedUser,
                    'Kata sandi kasir diubah oleh admin.',
                    $actor,
                );
            }
            $lockedUser->update(['password' => $password]);

            activity()->performedOn($lockedUser)->causedBy($actor)->log('Kata sandi staf diubah');

            return $lockedUser;
        });
    }

    public function archive(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($actor->is($lockedUser)) {
                throw ValidationException::withMessages(['user' => 'Akun yang sedang digunakan tidak dapat diarsipkan.']);
            }
            $this->guardAdminAvailability($lockedUser, User::ROLE_CASHIER, false);
            if ($lockedUser->role === User::ROLE_CASHIER) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $lockedUser,
                    'Akun kasir dihapus oleh admin.',
                    $actor,
                );
            }

            activity()->performedOn($lockedUser)->causedBy($actor)->log('Akun staf diarsipkan');
            $lockedUser->delete();
        });
    }

    private function normalizedEmail(?string $email): ?string
    {
        $normalized = str($email ?? '')->trim()->lower()->toString();

        return $normalized === '' ? null : $normalized;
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
