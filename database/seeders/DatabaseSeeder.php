<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Note: WithoutModelEvents is intentionally not used so Product::created
     * can create units, barcodes, prices, and inventory balances.
     */
    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'username' => 'admin', 'role' => User::ROLE_ADMIN, 'password' => 'password'],
        );
        if ($user->role !== User::ROLE_ADMIN) {
            $user->forceFill(['role' => User::ROLE_ADMIN])->save();
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->call(ProductSeeder::class);
    }
}
