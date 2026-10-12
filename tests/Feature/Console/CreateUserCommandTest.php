<?php

namespace Tests\Feature\Console;

use App\Models\Business;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_administrator_with_a_business_and_active_subscription(): void
    {
        $this->runCommand()->assertSuccessful();

        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $business = Business::query()->findOrFail($user->business_id);
        $location = Location::withoutGlobalScopes()->findOrFail($user->location_id);
        $subscription = Subscription::withoutGlobalScopes()->where('business_id', $business->id)->sole();

        $this->assertSame('Pemilik Toko', $user->name);
        $this->assertSame('owner', $user->username);
        $this->assertNull($user->phone);
        $this->assertSame(User::ROLE_ADMIN, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password-yang-aman', $user->password));

        $this->assertSame('Toko Prima', $business->name);
        $this->assertSame('PRM', $location->code);
        $this->assertSame(420, $location->timezone_offset);
        $this->assertSame(1, PosMachine::withoutGlobalScopes()->where('business_id', $business->id)->count());

        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertSame(2, $subscription->seat_quantity);
        $this->assertSame('manual', $subscription->provider);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertNull($subscription->current_period_ends_at);
        $this->assertTrue($subscription->permitsPosOperations());
    }

    public function test_it_reports_user_validation_errors_without_creating_anything(): void
    {
        User::withoutEvents(fn (): User => User::factory()->create(['email' => 'owner@example.test']));
        $businesses = Business::query()->count();

        $this->runCommand(password: 'short')->assertFailed();

        $this->assertSame(1, User::withTrashed()->where('email', 'owner@example.test')->count());
        $this->assertSame($businesses, Business::query()->count());
    }

    public function test_it_rolls_back_the_user_when_store_data_is_invalid(): void
    {
        $businesses = Business::query()->count();

        $this->runCommand(locationCode: 'kode salah!')->assertFailed();

        $this->assertSame(0, User::withTrashed()->where('email', 'owner@example.test')->count());
        $this->assertSame($businesses, Business::query()->count());
    }

    private function runCommand(
        string $password = 'password-yang-aman',
        string $locationCode = 'prm',
    ): PendingCommand {
        return $this->artisan('user:create')
            ->expectsQuestion('Name', 'Pemilik Toko')
            ->expectsQuestion('Email', 'Owner@Example.test')
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Business name', 'Toko Prima')
            ->expectsQuestion('Location name', 'Toko Prima Pusat')
            ->expectsQuestion('Location code (receipt prefix)', $locationCode)
            ->expectsQuestion('Address', 'Jl. Merdeka No. 1')
            ->expectsQuestion('City', 'Jakarta')
            ->expectsQuestion('Zip code', '10110')
            ->expectsQuestion('Country', 'Indonesia')
            ->expectsQuestion('Timezone', 'Asia/Jakarta');
    }
}
