<?php

namespace Tests\Feature\Settings;

use App\Models\BusinessSetting;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_business_settings(): void
    {
        $this->get(route('business.edit'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_open_business_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('business.edit'))
            ->assertForbidden();
    }

    public function test_admin_can_open_and_update_business_settings(): void
    {
        $admin = User::factory()->admin()->create();
        $template = [
            'header' => [['text' => '{nama_bisnis}', 'center' => true]],
            'footer' => [['text' => 'Footer lama tetap.', 'center' => true]],
        ];
        BusinessSetting::current()->update(['receipt_template' => $template]);

        $this->actingAs($admin)
            ->get(route('business.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Business')
                ->where('business.name', 'Toko Utama')
                ->where('business.location_code', 'UTAMA')
                ->where('section', 'business')
                ->has('locations'));

        $this->actingAs($admin)->from(route('business.edit'))->patch(route('business.update'), [
            'name' => 'Prima Mart',
            'address' => "Jl. Melati 1\nJakarta",
            'phone' => '08123456789',
        ])->assertRedirect(route('business.edit'));

        $this->assertDatabaseHas('business_settings', [
            'name' => 'Prima Mart',
            'phone' => '08123456789',
            'location_code' => 'UTAMA',
        ]);
        $this->assertSame($template, BusinessSetting::current()->receipt_template);
        $this->assertDatabaseHas('activity_log', ['subject_type' => BusinessSetting::class, 'event' => 'updated', 'causer_id' => $admin->id]);
    }

    public function test_locations_open_inside_business_setup(): void
    {
        $admin = User::factory()->admin()->create();
        Location::query()->firstOrFail()->update([
            'name' => 'prima mart',
            'address' => ' Jl. Melati 1 ',
            'city' => 'Jakarta',
            'zip_code' => ' ',
            'country' => 'Indonesia',
        ]);

        $this->actingAs($admin)
            ->get(route('business.locations'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Business')
                ->where('section', 'locations')
                ->where('locations.0.address_line', 'Jl. Melati 1, Jakarta, Indonesia')
                ->where('locations.0.initial', 'P')
                ->has('phoneCountries'));

        $this->actingAs($admin)
            ->get('/locations')
            ->assertRedirect(route('business.locations'));

        $this->actingAs($admin)
            ->get('/settings/business/lokasi')
            ->assertRedirect('/settings/business/locations');
    }

    public function test_cashier_cannot_open_receipt_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('receipt.edit'))
            ->assertForbidden();
    }

    public function test_shared_inertia_props_include_business_settings(): void
    {
        BusinessSetting::current()->update([
            'name' => 'Toko Shared',
            'location_code' => 'SHARED',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('business.name', 'Toko Shared')
                ->where('business.location_code', 'SHARED'));
    }
}
