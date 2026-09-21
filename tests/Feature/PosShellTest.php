<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_pos_modules(): void
    {
        $this->get(route('pos.index'))->assertRedirect(route('login'));
        $this->get(route('sales.index'))->assertRedirect(route('login'));
        $this->get(route('store-operations.index'))->assertRedirect(route('login'));
    }

    public function test_cashiers_cannot_open_the_management_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertForbidden();
    }

    public function test_cashiers_only_see_cashier_operational_modules(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('sales.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('sales/Index'));

        $this->actingAs($user)->get(route('store-operations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('store-operations/Index'));

        $this->actingAs($user)->get(route('pos.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pos/Index'));

        foreach (['dashboard', 'products.index', 'inventory.index', 'reports.index', 'shifts.index', 'customers.index', 'suppliers.index', 'branches.index', 'team.index', 'pos-machines.index'] as $route) {
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }

    public function test_manager_and_admin_navigation_permissions_are_shared_with_inertia(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get(route('products.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('catalog.manage')));
        $this->actingAs($manager)->get(route('team.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('pos-machines.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('pos.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('store-operations.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('pos.checkout'), [])->assertForbidden();
        $this->actingAs($manager)->postJson(route('store-operations.open'), [])->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('team.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/Index')
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('team.manage')));
        $this->actingAs($admin)->get(route('pos-machines.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos-machines/Index')
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('pos_machines.manage')));
        $this->actingAs($admin)->get(route('pos.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('store-operations.index'))->assertForbidden();
        $this->actingAs($admin)->postJson(route('pos.checkout'), [])->assertForbidden();
        $this->actingAs($admin)->postJson(route('store-operations.open'), [])->assertForbidden();
        $this->actingAs($admin)->get(route('team.index'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => ! $permissions->contains('pos.use')
                && ! $permissions->contains('shifts.operate')
                && ! $permissions->contains('returns.manage')));
    }
}
