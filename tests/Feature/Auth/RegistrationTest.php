<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_a_business_with_a_fourteen_day_trial(): void
    {
        $this->get('/register')->assertOk();
        $response = $this->post('/register', [
            'business_name' => 'Toko Maju',
            'location_name' => 'Cabang Utama',
            'name' => 'Pemilik Toko',
            'username' => 'pemilik',
            'email' => 'pemilik@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticated();
        $business = Business::query()->where('name', 'Toko Maju')->firstOrFail();
        $location = Location::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $subscription = Subscription::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();

        $this->assertSame('Cabang Utama', $location->name);
        $this->assertSame(Subscription::STATUS_TRIALING, $subscription->status);
        $this->assertSame(1, $subscription->seat_quantity);
        $this->assertTrue($subscription->trial_ends_at->between(now()->addDays(13), now()->addDays(15)));
        $this->assertDatabaseHas('users', ['business_id' => $business->id, 'username' => 'pemilik', 'role' => User::ROLE_ADMIN]);
        $this->assertDatabaseHas('pos_machines', ['business_id' => $business->id, 'location_id' => $location->id, 'code' => 'POS-01']);
    }
}
