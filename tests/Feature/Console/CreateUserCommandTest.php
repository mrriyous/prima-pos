<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_administrator_ready_for_onboarding(): void
    {
        $this->artisan('user:create')
            ->expectsQuestion('Name', 'Pemilik Toko')
            ->expectsQuestion('Email', 'Owner@Example.test')
            ->expectsQuestion('Phone number', '628123456789')
            ->expectsQuestion('Password', 'password-yang-aman')
            ->assertSuccessful();

        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();

        $this->assertSame('Pemilik Toko', $user->name);
        $this->assertSame('owner', $user->username);
        $this->assertSame('628123456789', $user->phone);
        $this->assertSame(User::ROLE_ADMIN, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->assigned_to_all_locations);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->business_id);
        $this->assertNull($user->location_id);
        $this->assertTrue(Hash::check('password-yang-aman', $user->password));
    }

    public function test_it_reports_validation_errors_without_creating_a_user(): void
    {
        User::withoutEvents(fn (): User => User::factory()->create(['email' => 'owner@example.test']));

        $this->artisan('user:create')
            ->expectsQuestion('Name', 'Pemilik Toko')
            ->expectsQuestion('Email', 'owner@example.test')
            ->expectsQuestion('Phone number', '123')
            ->expectsQuestion('Password', 'short')
            ->assertFailed();

        $this->assertSame(1, User::withTrashed()->where('email', 'owner@example.test')->count());
    }
}
