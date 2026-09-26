<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_operations_are_not_registered_as_web_routes(): void
    {
        foreach ([
            'pos.index',
            'pos.checkout',
            'pos.held-transactions.index',
            'pos.held-transactions.store',
            'pos.held-transactions.recall',
            'store-operations.index',
            'store-operations.open',
            'store-operations.movements.store',
            'store-operations.close',
        ] as $name) {
            $this->assertFalse(Route::has($name), "The web route [{$name}] must not exist.");
        }

        $this->get('/pos')->assertNotFound();
        $this->postJson('/pos/checkout')->assertNotFound();
        $this->get('/store-operations')->assertNotFound();
        $this->postJson('/store-operations/open')->assertNotFound();
    }

    public function test_cashiers_cannot_open_the_management_portal(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($cashier)->get(route('sales.index'))->assertForbidden();
    }

    public function test_management_permissions_do_not_include_pos_operations(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get(route('products.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('catalog.manage')
                    && ! $permissions->contains('pos.use')
                    && ! $permissions->contains('shifts.operate')));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('team.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/Index')
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('team.manage')
                    && ! $permissions->contains('pos.use')
                    && ! $permissions->contains('shifts.operate')));
    }
}
