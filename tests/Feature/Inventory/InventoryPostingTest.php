<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockAdjustmentService;
use App\Services\Inventory\StockReceivingService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class InventoryPostingTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_a_return_restocks_the_store_that_made_the_sale(): void
    {
        $manager = User::factory()->manager()->create(['assigned_to_all_locations' => true]);
        [$branch, $branchStock] = $this->branch($manager);
        $product = $this->product(0, 9000);
        $mainStock = app(InventoryService::class)->locationFor($manager->location_id);
        InventoryBalance::withoutGlobalScopes()->create([
            'business_id' => $manager->business_id, 'location_id' => $branch->id,
            'inventory_location_id' => $branchStock->id, 'product_id' => $product->id,
            'quantity' => 10, 'average_cost' => 9000, 'stock_value' => 90000,
        ]);
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $branch->id]);
        $machine = PosMachine::query()->create([
            'business_id' => $manager->business_id, 'location_id' => $branch->id,
            'name' => 'Mesin Cabang', 'code' => 'POS-CB', 'is_active' => true,
        ]);
        $sale = $this->checkout($this->openShift($cashier, 100000, $machine), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'notes' => 'Barang dikembalikan pelanggan.',
            'items' => [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'sellable', 'reason' => 'customer_request']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(9.0, $this->quantity($product, $branchStock));
        $this->assertSame(0.0, $this->quantity($product, $mainStock));
    }

    public function test_a_receiving_completed_from_another_store_posts_to_its_own_store(): void
    {
        $admin = User::factory()->admin()->create();
        [$branch, $branchStock] = $this->branch($admin);
        $main = $admin->location;
        $mainStock = app(InventoryService::class)->locationFor($main->id);
        app(TenantContext::class)->set($admin->business, $main, false);
        $product = $this->product(0, 5000);
        $receivings = app(StockReceivingService::class);
        $draft = $receivings->createDraft($admin, [
            'received_at' => now()->toDateTimeString(), 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE, 'notes' => null,
            'items' => [['product_id' => $product->id, 'unit_id' => $product->units()->value('id'), 'quantity' => 4, 'unit_cost' => 5000]],
        ]);

        app(TenantContext::class)->set($admin->business, $branch, false);
        $completed = $receivings->complete($admin, $draft);

        $this->assertSame($main->id, $completed->location_id);
        $this->assertSame(4.0, $this->quantity($product, $mainStock));
        $this->assertSame(0.0, $this->quantity($product, $branchStock));
        $this->assertSame(0.0, (float) $completed->items->first()->old_stock);
        $this->assertSame(4.0, (float) $completed->items->first()->new_stock);
    }

    public function test_an_adjustment_completed_from_another_store_posts_to_its_own_store(): void
    {
        $admin = User::factory()->admin()->create();
        [$branch, $branchStock] = $this->branch($admin);
        $main = $admin->location;
        $mainStock = app(InventoryService::class)->locationFor($main->id);
        app(TenantContext::class)->set($admin->business, $main, false);
        $product = $this->product(10, 5000);
        $adjustments = app(StockAdjustmentService::class);
        $draft = $adjustments->saveDraft($admin, [
            'reason' => StockAdjustment::REASON_DAMAGED, 'notes' => null,
            'items' => [['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'quantity' => -3]],
        ]);

        app(TenantContext::class)->set($admin->business, $branch, false);
        $completed = $adjustments->complete($admin, $draft);

        $this->assertSame(7.0, $this->quantity($product, $mainStock));
        $this->assertSame(0.0, $this->quantity($product, $branchStock));
        $this->assertSame(10.0, (float) $completed->items->first()->old_stock);
        $this->assertSame(7.0, (float) $completed->items->first()->new_stock);
    }

    public function test_movement_history_links_each_movement_to_its_source_document(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 5000);
        app(TenantContext::class)->set($manager->business, $manager->location, false);
        $receivings = app(StockReceivingService::class);
        $receiving = $receivings->complete($manager, $receivings->createDraft($manager, [
            'received_at' => now()->toDateTimeString(), 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE, 'notes' => null,
            'items' => [['product_id' => $product->id, 'unit_id' => $product->units()->value('id'), 'quantity' => 10, 'unit_cost' => 5000]],
        ]));
        $this->travel(1)->minutes();
        $sale = $this->checkout($this->openShift($cashier), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'notes' => 'Barang dikembalikan pelanggan.',
            'items' => [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'sellable', 'reason' => 'customer_request']],
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->get(route('inventory.movements'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('movements.data', 3)
                ->where('movements.data.0.type', 'sale_return')
                ->where('movements.data.0.reference_url', "/sales/{$sale->invoice_number}")
                ->where('movements.data.1.type', 'sale')
                ->where('movements.data.1.reference_number', $sale->invoice_number)
                ->where('movements.data.1.reference_url', "/sales/{$sale->invoice_number}")
                ->where('movements.data.1.lines.0.base_quantity', -2)
                ->where('movements.data.1.lines.0.quantity_label', '2 '.$product->units()->value('name'))
                ->where('movements.data.1.lines.0.total_cost_label', 'Rp 10.000')
                ->where('movements.data.2.reference_number', $receiving->number)
                ->where('movements.data.2.reference_url', "/stock-receivings/{$receiving->number}")
                ->where('movements.data.2.lines.0.balance_quantity_after_label', '10 pcs')
                ->where('movements.data.2.lines.0.total_cost_label', 'Rp 50.000'));
    }

    public function test_checkout_records_cost_and_a_later_receiving_does_not_change_it(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);
        $unit = $product->units()->firstOrFail();
        $inventory = app(InventoryService::class);
        $stock = $inventory->defaultLocation();
        $inventory->receive($manager, $product, $stock, $unit, 10, 10000);

        $this->checkout($this->openShift($cashier), $product, 2, 30000);
        $item = SaleItem::query()->firstOrFail();
        $this->assertFalse($item->stock_processed);
        $this->assertSame(10000.0, (float) $item->unit_cost);
        $this->assertSame(20000.0, (float) $item->cost_total);
        $this->assertSame(10000.0, (float) $item->gross_profit);

        $inventory->receive($manager, $product, $stock, $unit, 10, 12000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->assertSame(10000.0, (float) $item->fresh()->unit_cost);
        $balance = InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(18.0, (float) $balance->quantity);
        $this->assertSame(200000.0, (float) $balance->stock_value);
        $this->assertSame(11111.1111, (float) $balance->average_cost);
        $this->assertDatabaseMissing('inventory_transactions', ['type' => 'cost_correction']);
    }

    public function test_receiving_into_negative_stock_posts_a_cost_correction_and_keeps_the_purchase_cost(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);
        $unit = $product->units()->firstOrFail();
        $inventory = app(InventoryService::class);
        $stock = $inventory->defaultLocation();
        $shift = $this->openShift($cashier);

        $inventory->receive($manager, $product, $stock, $unit, 10, 10000);
        $this->checkout($shift, $product, 15, 300000);
        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertBalance($product, -5, 10000, -50000);

        $inventory->receive($manager, $product, $stock, $unit, 10, 12000, notes: 'SR-UJI');

        $this->assertBalance($product, 5, 12000, 60000);
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'cost_correction', 'notes' => 'Selisih HPP: 5 pcs terjual sebelum diterima (SR-UJI)']);
        $this->assertDatabaseHas('inventory_transaction_lines', ['product_id' => $product->id, 'base_quantity' => 0, 'unit_cost' => 2000, 'total_cost' => -10000]);
        $this->actingAs($manager)->get(route('inventory.movements', ['type' => 'cost_correction']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('movements.data', 1)
                ->where('movements.data.0.type', 'cost_correction')
                ->where('movements.data.0.type_label', 'Selisih HPP'));

        $this->checkout($shift, $product, 5, 100000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->assertSame(12000.0, (float) SaleItem::query()->latest('id')->value('unit_cost'));
        $this->assertBalance($product, 0, 12000, 0);
        $this->assertSame(0.0, round((float) DB::table('inventory_transaction_lines')->where('product_id', $product->id)->sum('total_cost'), 2));
    }

    public function test_a_receiving_smaller_than_the_shortfall_corrects_only_the_units_it_covers(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);
        $unit = $product->units()->firstOrFail();
        $inventory = app(InventoryService::class);
        $stock = $inventory->defaultLocation();

        $inventory->receive($manager, $product, $stock, $unit, 10, 10000);
        $this->checkout($this->openShift($cashier), $product, 15, 300000);
        $this->artisan('sales:process-stock')->assertSuccessful();
        $inventory->receive($manager, $product, $stock, $unit, 3, 12000);

        $this->assertBalance($product, -2, 12000, -20000);
        $this->assertDatabaseHas('inventory_transaction_lines', ['product_id' => $product->id, 'base_quantity' => 0, 'total_cost' => -6000]);
    }

    public function test_receiving_after_selling_at_catalog_cost_corrects_against_that_cost(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);
        $inventory = app(InventoryService::class);

        $this->checkout($this->openShift($cashier), $product, 5, 100000);
        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(-40000.0, (float) InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->value('stock_value'));

        $inventory->receive($manager, $product, $inventory->defaultLocation(), $product->units()->firstOrFail(), 10, 12000);

        $this->assertBalance($product, 5, 12000, 60000);
        $this->assertDatabaseHas('inventory_transaction_lines', ['product_id' => $product->id, 'base_quantity' => 0, 'total_cost' => -20000]);
    }

    public function test_sale_cost_is_the_average_when_the_sale_happened(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->product(0, 8000);
        $unit = $product->units()->firstOrFail();
        $inventory = app(InventoryService::class);
        $stock = $inventory->defaultLocation();

        $this->travelTo(Carbon::parse('2026-10-09 08:00:00', 'UTC'));
        $inventory->receive($manager, $product, $stock, $unit, 10, 10000);
        $this->travelTo(Carbon::parse('2026-10-09 12:00:00', 'UTC'));
        $inventory->receive($manager, $product, $stock, $unit, 10, 12000);

        $this->assertSame(10000.0, $inventory->saleCost($product, $manager->location_id, Carbon::parse('2026-10-09 10:00:00', 'UTC')));
        $this->assertSame(11000.0, $inventory->saleCost($product, $manager->location_id, Carbon::parse('2026-10-09 13:00:00', 'UTC')));
        $this->assertSame(8000.0, $inventory->saleCost($product, $manager->location_id, Carbon::parse('2026-10-09 07:00:00', 'UTC')));
    }

    public function test_a_product_sold_before_any_receiving_uses_the_catalog_cost(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);

        $this->checkout($this->openShift($cashier), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        $item = SaleItem::query()->firstOrFail();
        $this->assertSame(8000.0, (float) $item->unit_cost);
        $this->assertSame(16000.0, (float) $item->cost_total);
        $this->assertSame(14000.0, (float) $item->gross_profit);
    }

    public function test_a_sale_recorded_without_a_cost_is_costed_when_its_stock_is_deducted(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create(['business_id' => $manager->business_id, 'location_id' => $manager->location_id]);
        $product = $this->product(0, 8000);
        app(InventoryService::class)->receive($manager, $product, app(InventoryService::class)->defaultLocation(), $product->units()->firstOrFail(), 10, 9000);
        $this->checkout($this->openShift($cashier), $product, 2, 30000);
        SaleItem::query()->update(['unit_cost' => 0, 'cost_total' => 0, 'gross_profit' => 0]);

        $this->artisan('sales:process-stock')->assertSuccessful();

        $item = SaleItem::query()->firstOrFail();
        $this->assertTrue($item->stock_processed);
        $this->assertSame(9000.0, (float) $item->unit_cost);
        $this->assertSame(18000.0, (float) $item->cost_total);
    }

    /** @return array{Location, InventoryLocation} */
    private function branch(User $owner): array
    {
        $branch = Location::query()->create([
            'business_id' => $owner->business_id, 'name' => 'Cabang Dua', 'code' => 'CBG-02',
            'timezone_offset' => 420, 'is_active' => true,
        ]);
        $stock = InventoryLocation::query()->create([
            'business_id' => $owner->business_id, 'location_id' => $branch->id,
            'name' => 'Gudang Cabang Dua', 'code' => 'INV-CBG-02', 'type' => 'store',
            'is_default' => true, 'is_active' => true,
        ]);

        return [$branch, $stock];
    }

    private function product(int $stock, float $cost): Product
    {
        return $this->seedProduct([
            'name' => 'Teh Botol', 'sku' => 'TEH-'.str()->upper(str()->random(6)),
            'barcode' => (string) fake()->unique()->numberBetween(1000000000, 9999999999), 'unit' => 'pcs',
            'cost_price' => $cost, 'selling_price' => 15000, 'stock_quantity' => $stock,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
    }

    private function assertBalance(Product $product, float $quantity, float $average, float $value): void
    {
        $balance = InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame(
            [$quantity, $average, $value],
            [(float) $balance->quantity, (float) $balance->average_cost, (float) $balance->stock_value],
        );
    }

    private function quantity(Product $product, InventoryLocation $stock): float
    {
        return (float) InventoryBalance::withoutGlobalScopes()
            ->where('product_id', $product->id)
            ->where('inventory_location_id', $stock->id)
            ->value('quantity');
    }
}
