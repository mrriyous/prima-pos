<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_settings_redirect_to_settings_hub(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/profile')
            ->assertRedirect('/settings');
    }

    public function test_settings_hub_sends_admin_to_business_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('settings'))
            ->assertRedirect(route('business.edit'));
    }

    public function test_settings_hub_sends_cashier_to_security_settings(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)
            ->get(route('settings'))
            ->assertRedirect(route('security.edit'));
    }

    public function test_appearance_settings_redirect_to_settings_hub(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertRedirect('/settings');
    }

    public function test_legacy_profile_mutation_routes_are_inaccessible(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/settings/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])->assertRedirect('/settings');

        $this->actingAs($user)->post('/settings/profile/avatar')->assertNotFound();
        $this->actingAs($user)->delete('/settings/profile/avatar')->assertNotFound();
        $this->actingAs($user)->delete('/settings/profile')->assertRedirect('/settings');
    }
}
