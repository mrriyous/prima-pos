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

    public function test_settings_hub_is_available_to_admins(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/Index'));
    }

    public function test_settings_hub_is_available_to_cashiers(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)
            ->get(route('settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/Index'));
    }

    public function test_appearance_settings_redirect_to_settings_hub(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('appearance.edit'))
            ->assertRedirect('/settings');
    }

    public function test_printer_settings_are_not_available_on_the_web(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/settings/printer')
            ->assertNotFound();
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
