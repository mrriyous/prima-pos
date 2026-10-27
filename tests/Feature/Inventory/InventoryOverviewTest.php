<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_reports_stock_health_with_server_formatted_labels(): void
    {
        $user = User::factory()->manager()->create();
        $this->createProduct('Aqua 600ml', stock: 1250, minimum: 10, cost: 2880);
        $this->createProduct('Beras 5kg', stock: 1, minimum: 2, cost: 71760);
        $this->createProduct('Teh Botol', stock: 0, minimum: 2, cost: 6900);
        $this->createProduct('Produk Lama', stock: 0, minimum: 2, cost: 5000, active: false);

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/Index')
                ->where('stats.product_count', 4)
                ->where('stats.total_value_label', 'Rp 3.671.760')
                ->where('stats.low_stock_count', 1)
                ->where('stats.out_of_stock_count', 1)
                ->where('statusTabs', [
                    ['value' => 'all', 'label' => 'Semua Produk', 'count' => 4],
                    ['value' => 'low', 'label' => 'Stok Menipis', 'count' => 1],
                    ['value' => 'out', 'label' => 'Stok Habis', 'count' => 1],
                    ['value' => 'idle', 'label' => 'Tanpa Pergerakan', 'count' => 0],
                ])
                ->where('balances.data.0.product', 'Aqua 600ml')
                ->where('balances.data.0.quantity_label', '1.250 pcs')
                ->where('balances.data.0.minimum_stock_label', 'Min. 10 pcs')
                ->where('balances.data.0.average_cost_label', 'Rp 2.880')
                ->where('balances.data.0.stock_value_label', 'Rp 3.600.000')
                ->where('balances.data.0.stock_status_label', 'Aman')
                ->where('balances.data.1.stock_status', 'low')
                ->where('balances.data.2.stock_status', 'inactive')
                ->where('balances.data.3.stock_status', 'out')
                ->where('balances.data.3.stock_status_label', 'Habis'));
    }

    public function test_status_tabs_separate_low_stock_from_out_of_stock(): void
    {
        $user = User::factory()->manager()->create();
        $this->createProduct('Aman', stock: 50, minimum: 5);
        $this->createProduct('Menipis', stock: 3, minimum: 5);
        $this->createProduct('Habis', stock: 0, minimum: 5);

        $this->actingAs($user)->get(route('inventory.index', ['status' => 'low']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('balances.data', 1)
                ->where('balances.data.0.product', 'Menipis')
                ->where('filters.status', 'low'));

        $this->actingAs($user)->get(route('inventory.index', ['status' => 'out']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('balances.data', 1)
                ->where('balances.data.0.product', 'Habis'));
    }

    public function test_idle_tab_lists_old_stock_without_recent_sales(): void
    {
        $user = User::factory()->manager()->create();
        $idle = $this->createProduct('Tidak Laku', stock: 20, minimum: 2);
        $selling = $this->createProduct('Laris', stock: 20, minimum: 2);
        $this->createProduct('Baru Datang', stock: 20, minimum: 2);
        $emptyOld = $this->createProduct('Kosong Lama', stock: 0, minimum: 0);

        InventoryBalance::query()
            ->whereIn('product_id', [$idle->id, $selling->id, $emptyOld->id])
            ->update(['created_at' => now()->subDays(InventoryBalance::IDLE_DAYS + 10)]);
        $sellingUnit = $selling->units()->where('is_base_unit', true)->firstOrFail();
        app(InventoryService::class)->issue($user, $selling, app(InventoryService::class)->defaultLocation(), $sellingUnit, 1, 'sale');

        $this->actingAs($user)->get(route('inventory.index', ['status' => 'idle']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('balances.data', 1)
                ->where('balances.data.0.product', 'Tidak Laku')
                ->where('idleDays', InventoryBalance::IDLE_DAYS));
    }

    public function test_table_sorts_and_filters_by_category(): void
    {
        $user = User::factory()->manager()->create();
        $drinks = $this->category('Minuman');
        $this->createProduct('Air Mineral', stock: 10, minimum: 1, cost: 1000, category: $drinks);
        $this->createProduct('Kopi Botol', stock: 10, minimum: 1, cost: 9000, category: $drinks);
        $this->createProduct('Sabun', stock: 10, minimum: 1, cost: 5000);

        $this->actingAs($user)->get(route('inventory.index', ['sort' => 'stock_value', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('balances.data.0.product', 'Kopi Botol')
                ->where('balances.data.1.product', 'Sabun')
                ->where('balances.data.2.product', 'Air Mineral'));

        $this->actingAs($user)->get(route('inventory.index', ['category' => (string) $drinks->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('balances.data', 2)
                ->where('statusTabs.0.count', 2)
                ->where('stats.product_count', 3));
    }

    public function test_export_streams_the_filtered_table_as_csv(): void
    {
        $user = User::factory()->manager()->create();
        $this->createProduct('Gula Pasir', stock: 3, minimum: 5, cost: 15250.5);
        $this->createProduct('Garam', stock: 40, minimum: 5, cost: 4000);

        $response = $this->actingAs($user)->get(route('inventory.export', ['status' => 'low']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $lines = explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $response->streamedContent())));
        $this->assertCount(2, $lines);
        $this->assertSame('SKU;Produk;Kategori;Lokasi;Stok;Satuan;"Stok minimum";Status;"Nilai per unit";"Nilai stok"', $lines[0]);
        $this->assertStringContainsString(';"Gula Pasir";', $lines[1]);
        $this->assertStringEndsWith(';3;pcs;5;Menipis;15250,5;45751,5', $lines[1]);
    }

    public function test_cashiers_cannot_open_or_export_inventory(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)->get(route('inventory.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('inventory.export'))->assertForbidden();
    }

    private function category(string $name): ProductCategory
    {
        return ProductCategory::create([
            'name' => $name,
            'slug' => str()->slug($name).'-'.str()->lower(str()->random(6)),
            'is_active' => true,
        ]);
    }

    private function createProduct(string $name, int $stock, int $minimum, float $cost = 8000, bool $active = true, ?ProductCategory $category = null): Product
    {
        return $this->seedProduct([
            'product_category_id' => ($category ?? $this->category('Umum'))->id,
            'name' => $name,
            'sku' => 'SKU-'.str()->upper(str()->random(6)),
            'barcode' => (string) fake()->unique()->numberBetween(1000000000, 9999999999),
            'unit' => 'pcs',
            'cost_price' => $cost,
            'selling_price' => $cost * 1.2,
            'stock_quantity' => $stock,
            'minimum_stock' => $minimum,
            'is_active' => $active,
        ]);
    }
}
