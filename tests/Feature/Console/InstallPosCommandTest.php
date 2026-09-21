<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InstallPosCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_initial_administrator(): void
    {
        config()->set('pos.installer', [
            'admin_name' => 'Pemilik Toko',
            'admin_username' => 'pemilik',
            'admin_email' => 'owner@example.test',
            'admin_password' => 'password-yang-aman',
        ]);

        $this->artisan('pos:install')->assertSuccessful();

        $admin = User::query()->where('email', 'owner@example.test')->firstOrFail();

        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertSame('pemilik', $admin->username);
        $this->assertTrue($admin->is_active);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('password-yang-aman', $admin->password));
        $this->assertDatabaseHas('pos_machines', ['code' => 'POS-UTAMA', 'is_active' => true]);
    }

    public function test_it_does_not_reset_an_existing_administrator(): void
    {
        $admin = User::factory()->admin()->create([
            'password' => 'existing-password',
        ]);

        config()->set('pos.installer', [
            'admin_name' => 'Nama Baru',
            'admin_username' => 'admin-baru',
            'admin_email' => $admin->email,
            'admin_password' => 'new-password-value',
        ]);

        $this->artisan('pos:install')->assertSuccessful();

        $admin->refresh();

        $this->assertNotSame('Nama Baru', $admin->name);
        $this->assertTrue(Hash::check('existing-password', $admin->password));
    }
}
