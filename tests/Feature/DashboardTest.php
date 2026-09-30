<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_uses_live_sales_and_inventory_data(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create();
        $product = Product::create([
            'name' => 'Biskuit Kelapa',
            'sku' => 'BSK-001',
            'barcode' => '8991001001',
            'unit' => 'pcs',
            'cost_price' => 9000,
            'selling_price' => 12500,
            'stock_quantity' => 10,
            'minimum_stock' => 8,
            'is_active' => true,
        ]);
        $this->checkout($this->openShift($cashier), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('summary.net_sales', 'Rp 25.000')
                ->where('summary.transaction_count', 1)
                ->where('summary.average_sale', 'Rp 25.000')
                ->where('summary.low_stock_count', 1)
                ->where('summary.product_count', 1)
                ->has('recentSales', 1)
                ->where('recentSales.0.total', 'Rp 25.000')
                ->has('lowStock', 1)
                ->where('lowStock.0.product', 'Biskuit Kelapa')
                ->has('openShifts', 1)
                ->has('shiftSales', 1));
    }
}
