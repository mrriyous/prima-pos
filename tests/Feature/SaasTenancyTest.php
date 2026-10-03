<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_scope_keeps_catalogs_isolated(): void
    {
        [$businessA, $locationA] = $this->tenant('Alpha');
        [$businessB, $locationB] = $this->tenant('Beta');

        app(TenantContext::class)->set($businessA, $locationA);
        $this->seedProduct($this->product('ALPHA-1', 'Produk Alpha'));

        app(TenantContext::class)->set($businessB, $locationB);
        $this->seedProduct($this->product('BETA-1', 'Produk Beta'));

        $this->assertSame(['BETA-1'], Product::query()->pluck('sku')->all());
        $this->assertSame(1, Product::withoutGlobalScopes()->where('business_id', $businessA->id)->count());
    }

    public function test_device_bootstrap_returns_its_business_location_and_machine(): void
    {
        [$business, $location] = $this->tenant('Toko Device');
        Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_TRIALING,
            'seat_quantity' => 1,
            'price_per_seat' => 99000,
            'currency' => 'IDR',
            'trial_ends_at' => now()->addDays(14),
        ]);
        app(TenantContext::class)->set($business, $location);
        $token = 'ppd_test_device_token';
        $deviceId = 'device-installation-1';
        $machine = PosMachine::create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'name' => 'Kasir Depan',
            'code' => 'POS-01',
            'is_active' => true,
            'device_token_hash' => hash('sha256', $token),
            'device_installation_hash' => hash('sha256', $deviceId),
            'device_token_expires_at' => now()->addDay(),
            'device_assigned_at' => now(),
        ]);

        $this->withHeaders([
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $token,
            'X-Device-ID' => $deviceId,
        ])->getJson('/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('business.id', $business->id)
            ->assertJsonPath('location.id', $location->id)
            ->assertJsonPath('pos_machine.id', $machine->id)
            ->assertJsonPath('subscription.status', Subscription::STATUS_TRIALING);
    }

    public function test_expired_trial_blocks_device_assignment(): void
    {
        [$business, $location] = $this->tenant('Trial Selesai');
        Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_TRIALING,
            'seat_quantity' => 1,
            'price_per_seat' => 99000,
            'currency' => 'IDR',
            'trial_ends_at' => now()->subMinute(),
        ]);
        $token = 'ppd_expired_trial';
        PosMachine::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'name' => 'Kasir',
            'code' => 'POS-01',
            'is_active' => true,
            'device_token_hash' => hash('sha256', $token),
            'device_token_expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/device/assign', [
            'token' => $token,
            'installation_id' => 'new-device-installation-identifier-0001',
        ])->assertStatus(402)->assertJsonPath('code', 'subscription_required');
    }

    public function test_admin_can_create_another_location_in_the_same_business(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/locations', [
            'name' => 'Cabang Timur',
            'code' => 'TIMUR',
            'address' => 'Jl. Pemuda No. 8',
            'city' => 'Jakarta',
            'zip_code' => '13220',
            'country' => 'Indonesia',
            'phone' => '021123456',
            'email' => 'timur@toko.test',
            'timezone' => 'Asia/Jakarta',
        ])->assertRedirect(route('business.locations'));

        $this->assertDatabaseHas('locations', [
            'business_id' => $admin->business_id,
            'name' => 'Cabang Timur',
            'code' => 'TIMUR',
            'address' => 'Jl. Pemuda No. 8',
            'city' => 'Jakarta',
            'zip_code' => '13220',
            'country' => 'Indonesia',
            'phone' => '021123456',
            'email' => 'timur@toko.test',
        ]);
        $created = Location::query()->where('code', 'TIMUR')->first();
        $this->assertNotNull($created);
        $this->assertCount(7, $created->opening_hours);
        $this->assertSame('08:00', $created->opening_hours[0]['segments'][0]['start']);
        $this->assertSame('21:00', $created->opening_hours[0]['segments'][0]['end']);
    }

    public function test_editing_a_location_can_keep_its_own_code(): void
    {
        $admin = User::factory()->admin()->create();
        $location = Location::query()->where('business_id', $admin->business_id)->first();
        $this->assertNotNull($location);

        $this->actingAs($admin)->put("/locations/{$location->id}", [
            'name' => 'Toko Pusat',
            'code' => $location->code,
            'timezone' => 'Asia/Jakarta',
            'country' => 'Indonesia',
        ])->assertRedirect(route('business.locations'));

        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
            'name' => 'Toko Pusat',
            'code' => $location->code,
        ]);
    }

    public function test_route_model_binding_cannot_cross_business_boundary(): void
    {
        [$businessA, $locationA] = $this->tenant('Pemilik A');
        [$businessB, $locationB] = $this->tenant('Pemilik B');
        app(TenantContext::class)->set($businessB, $locationB);
        $foreignProduct = $this->seedProduct($this->product('B-SECRET', 'Produk Bisnis B'));
        $admin = User::withoutGlobalScopes()->create([
            'business_id' => $businessA->id,
            'location_id' => $locationA->id,
            'name' => 'Admin A',
            'username' => 'adminA',
            'email' => 'admin-a@example.com',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => 'password',
        ]);

        $this->actingAs($admin)->get("/products/{$foreignProduct->id}/edit")->assertNotFound();
    }

    public function test_manager_is_scoped_to_assigned_location_while_admin_sees_the_business(): void
    {
        [$business, $locationA] = $this->tenant('Multi Lokasi');
        $locationB = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Lokasi B',
            'code' => 'B',
            'is_active' => true,
        ]);
        PosMachine::withoutGlobalScopes()->create(['business_id' => $business->id, 'location_id' => $locationA->id, 'name' => 'POS A', 'code' => 'A', 'is_active' => true]);
        PosMachine::withoutGlobalScopes()->create(['business_id' => $business->id, 'location_id' => $locationB->id, 'name' => 'POS B', 'code' => 'B', 'is_active' => true]);
        $manager = User::withoutGlobalScopes()->create([
            'business_id' => $business->id, 'location_id' => $locationA->id, 'name' => 'Manager A',
            'username' => 'managerA', 'email' => 'manager-a@example.com', 'role' => User::ROLE_MANAGER,
            'is_active' => true, 'password' => 'password',
        ]);
        $admin = User::withoutGlobalScopes()->create([
            'business_id' => $business->id, 'location_id' => $locationA->id, 'name' => 'Admin',
            'username' => 'adminMulti', 'email' => 'admin-multi@example.com', 'role' => User::ROLE_ADMIN,
            'is_active' => true, 'password' => 'password',
        ]);

        app(TenantContext::class)->setFromUser($manager);
        $this->assertSame(['A'], PosMachine::query()->pluck('code')->all());

        app(TenantContext::class)->setFromUser($admin);
        $this->assertSame(['A', 'B'], PosMachine::query()->orderBy('code')->pluck('code')->all());
    }

    /** @return array{Business, Location} */
    private function tenant(string $name): array
    {
        $business = Business::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'status' => Business::STATUS_ACTIVE]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Lokasi Utama',
            'code' => 'UTAMA',
            'is_active' => true,
        ]);

        return [$business, $location];
    }

    /** @return array<string, mixed> */
    private function product(string $sku, string $name): array
    {
        return [
            'name' => $name,
            'sku' => $sku,
            'unit' => 'pcs',
            'cost_price' => 1000,
            'selling_price' => 1500,
            'stock_quantity' => 0,
            'minimum_stock' => 0,
            'is_active' => true,
        ];
    }
}
