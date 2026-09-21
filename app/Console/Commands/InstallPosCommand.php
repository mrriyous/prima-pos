<?php

namespace App\Console\Commands;

use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class InstallPosCommand extends Command
{
    protected $signature = 'pos:install';

    protected $description = 'Create the initial PrimaPOS administrator when needed';

    public function handle(): int
    {
        $machine = PosMachine::withTrashed()->firstOrCreate(
            ['code' => 'POS-UTAMA'],
            ['name' => 'Mesin POS Utama', 'is_active' => true],
        );
        if ($machine->trashed() || ! $machine->is_active) {
            $machine->restore();
            $machine->forceFill(['is_active' => true])->save();
        }

        if (User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->exists()) {
            $this->components->info('Administrator already exists.');

            return self::SUCCESS;
        }

        $credentials = [
            'name' => config('pos.installer.admin_name'),
            'username' => config('pos.installer.admin_username'),
            'email' => config('pos.installer.admin_email'),
            'password' => config('pos.installer.admin_password'),
        ];
        $existingUser = User::withTrashed()->where('email', $credentials['email'])->first();

        $validator = Validator::make($credentials, [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('users', 'username')->ignore($existingUser?->id)],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            $this->components->error(
                'Konfigurasi administrator awal tidak valid: '.$validator->errors()->first(),
            );

            return self::FAILURE;
        }

        if ($existingUser !== null) {
            $existingUser->restore();
            $existingUser->forceFill([
                'name' => $credentials['name'],
                'username' => $credentials['username'],
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ])->save();

            $this->components->info('Pengguna yang ada telah diaktifkan sebagai administrator.');

            return self::SUCCESS;
        }

        $admin = User::query()->create([
            ...$credentials,
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $admin->forceFill(['email_verified_at' => now()])->save();

        $this->components->info('Administrator awal berhasil dibuat.');

        return self::SUCCESS;
    }
}
