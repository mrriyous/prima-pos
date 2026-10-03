<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class InventoryCostTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_receiving_stock_updates_moving_average_cost_and_ledger(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        app(InventoryService::class)->receive(
            $user,
            $product,
            $unit,
            10,
            10000,
            'stock_receipt',
            'Penerimaan pengujian',
        );

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(20.0, (float) $balance->quantity);
        $this->assertSame(9000.0, (float) $balance->average_cost);
        $this->assertSame(180000.0, (float) $balance->stock_value);
        $product->refresh();
        $this->assertSame(20, $product->stock_quantity);
        $this->assertSame(8000.0, (float) $product->cost_price);
        $this->assertSame(9000.0, (float) $product->average_cost_price);

        $this->assertDatabaseHas('inventory_transactions', ['type' => 'stock_receipt', 'notes' => 'Penerimaan pengujian']);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'quantity' => 10,
            'base_quantity' => 10,
            'unit_cost' => 10000,
            'total_cost' => 100000,
            'balance_quantity_after' => 20,
            'average_cost_after' => 9000,
        ]);
    }

    public function test_receiving_a_larger_unit_converts_quantity_and_cost_to_base_unit(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 0, cost: 0);
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 10,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);

        app(InventoryService::class)->receive(
            $user,
            $product,
            $carton,
            2,
            90000,
            'stock_receipt',
        );

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(20.0, (float) $balance->quantity);
        $this->assertSame(9000.0, (float) $balance->average_cost);
        $this->assertSame(180000.0, (float) $balance->stock_value);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_unit_id' => $carton->id,
            'quantity' => 2,
            'base_quantity' => 20,
            'unit_cost' => 9000,
        ]);
    }

    public function test_sale_keeps_cost_and_profit_snapshot_after_mav_changes(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        app(InventoryService::class)->receive(
            $manager,
            $product,
            $unit,
            10,
            10000,
            'stock_receipt',
        );
        $this->checkout($this->openShift($cashier), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'quantity_in_base_unit' => 2,
            'unit_cost' => 9000,
            'cost_total' => 18000,
            'gross_profit' => 7000,
        ]);
        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(18.0, (float) $balance->quantity);
        $this->assertSame(9000.0, (float) $balance->average_cost);
        $this->assertSame(162000.0, (float) $balance->stock_value);
    }

    public function test_physical_count_adjusts_stock_value_and_records_the_variance(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);

        $this->actingAs($manager)->post(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'counted_quantity' => 7,
            'reason' => 'Stok opname bulanan',
        ])->assertRedirect(route('inventory.index'));

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(7.0, (float) $balance->quantity);
        $this->assertSame(56000.0, (float) $balance->stock_value);
        $this->assertSame(7, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'stock_count',
            'notes' => 'Stok opname bulanan',
        ]);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'base_quantity' => -3,
            'total_cost' => -24000,
            'balance_quantity_after' => 7,
            'average_cost_after' => 8000,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Stok disesuaikan berdasarkan hitung fisik',
        ]);
    }

    public function test_inventory_page_lists_balances_without_unit_barcode_options(): void
    {
        $user = User::factory()->manager()->create();
        $this->createProduct(stock: 10, cost: 8000);

        $this->actingAs($user)->get(route('inventory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/Index')
                ->missing('units')
                ->has('balances.data', 1)
                ->where('balances.data.0.product', 'Biskuit Kelapa')
                ->has('balances.data.0.product_option.units')
                ->has('stats.total_value_label')
                ->missing('transactions'));
    }

    public function test_stock_movement_history_page_filters_by_type_and_search(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        app(InventoryService::class)->receive(
            $user,
            $product,
            $unit,
            5,
            9000,
            'stock_receipt',
            'Nota penerimaan uji',
        );
        $this->actingAs($user)->post(route('inventory.issues.store'), [
            'product_unit_id' => $unit->id,
            'quantity' => 1,
            'notes' => 'Pemakaian internal',
        ])->assertRedirect(route('inventory.index'));

        $this->actingAs($user)->get(route('inventory.movements', [
            'type' => 'receipt',
            'search' => 'Nota penerimaan',
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/Movements')
                ->has('movements.data', 1)
                ->where('movements.data.0.type', 'stock_receipt')
                ->where('filters.type', 'receipt'));

        $this->actingAs($user)->get(route('inventory.movements', ['type' => 'issue']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('movements.data', 1)
                ->where('movements.data.0.type', 'stock_issue'));
    }

    public function test_product_search_returns_the_product_not_each_barcode_or_unit(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 20, cost: 8000);
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 10,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);
        $cartonBarcode = '8991111222333';
        $carton->barcodes()->create([
            'product_id' => $product->id,
            'barcode' => $cartonBarcode,
            'barcode_type' => 'ean',
            'is_primary' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->getJson(route('inventory.products.search', ['q' => $cartonBarcode]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.name', 'Biskuit Kelapa')
            ->assertJsonCount(2, 'data.0.units')
            ->assertJsonMissingPath('data.0.barcode');

        $this->actingAs($user)
            ->getJson(route('inventory.products.search', ['q' => 'Biskuit']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.units.1.name', 'Karton');
    }

    public function test_product_search_judges_low_stock_from_the_ledger_balance(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 20, cost: 8000);
        InventoryBalance::query()->where('product_id', $product->id)->update(['quantity' => 2.5]);
        $product->update(['stock_quantity' => 2]);

        $this->actingAs($user)
            ->getJson(route('inventory.products.search', ['q' => 'Biskuit']))
            ->assertOk()
            ->assertJsonPath('data.0.stock', 2.5)
            ->assertJsonPath('data.0.is_low_stock', false);

        InventoryBalance::query()->where('product_id', $product->id)->update(['quantity' => 2]);

        $this->actingAs($user)
            ->getJson(route('inventory.products.search', ['q' => 'Biskuit']))
            ->assertOk()
            ->assertJsonPath('data.0.is_low_stock', true);
    }

    public function test_issuing_stock_reduces_balance_and_records_the_ledger(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 20, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('inventory.issues.store'), [
            'product_unit_id' => $unit->id,
            'quantity' => 3,
            'notes' => 'Kemasan rusak saat kirim',
        ])->assertRedirect(route('inventory.index'));

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(17.0, (float) $balance->quantity);
        $this->assertSame(136000.0, (float) $balance->stock_value);
        $this->assertSame(17, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'stock_issue',
            'notes' => 'Kemasan rusak saat kirim',
        ]);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'quantity' => -3,
            'base_quantity' => -3,
            'total_cost' => -24000,
            'balance_quantity_after' => 17,
        ]);
    }

    public function test_issuing_a_larger_unit_converts_to_base_stock(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 20, cost: 8000);
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 10,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('inventory.issues.store'), [
            'product_unit_id' => $carton->id,
            'quantity' => 1,
            'notes' => 'Pemakaian internal dapur',
        ])->assertRedirect(route('inventory.index'));

        $balance = InventoryBalance::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(10.0, (float) $balance->quantity);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_unit_id' => $carton->id,
            'quantity' => -1,
            'base_quantity' => -10,
        ]);
    }

    public function test_issuing_more_than_available_stock_is_rejected(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createProduct(stock: 2, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->from(route('inventory.index'))->post(route('inventory.issues.store'), [
            'product_unit_id' => $unit->id,
            'quantity' => 5,
            'notes' => 'Koreksi stok rusak',
        ])->assertRedirect(route('inventory.index'))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(2.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }

    public function test_cashiers_cannot_search_or_issue_inventory(): void
    {
        $cashier = User::factory()->create();
        $product = $this->createProduct(stock: 10, cost: 8000);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($cashier)->getJson(route('inventory.products.search', ['q' => 'Biskuit']))
            ->assertForbidden();
        $this->actingAs($cashier)->post(route('inventory.issues.store'), [
            'product_unit_id' => $unit->id,
            'quantity' => 1,
            'notes' => 'Tidak boleh dari kasir',
        ])->assertForbidden();
    }

    private function createProduct(int $stock, float $cost): Product
    {
        $category = ProductCategory::create([
            'name' => 'Makanan',
            'slug' => 'makanan-'.str()->lower(str()->random(6)),
            'is_active' => true,
        ]);

        return $this->seedProduct([
            'product_category_id' => $category->id,
            'name' => 'Biskuit Kelapa',
            'sku' => 'BSK-'.str()->upper(str()->random(6)),
            'barcode' => (string) fake()->unique()->numberBetween(1000000000, 9999999999),
            'unit' => 'pcs',
            'cost_price' => $cost,
            'selling_price' => 12500,
            'stock_quantity' => $stock,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);
    }
}
