<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_and_create_adjustments(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->seedProduct([
            'name' => 'Air Mineral', 'sku' => 'AIR-01', 'barcode' => '8990001', 'unit' => 'pcs',
            'cost_price' => 3000, 'selling_price' => 5000, 'stock_quantity' => 10,
            'minimum_stock' => 2, 'is_active' => true,
        ]);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($admin)->get(route('inventory.adjustments.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/adjustments/Index')->has('adjustments.data', 0)->where('filters.search', ''));
        $this->actingAs($admin)->get(route('inventory.adjustments.create'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('inventory/adjustments/Form')->has('reasonOptions', 5));
        $this->actingAs($admin)->post(route('inventory.adjustments.store'), [
            'adjusted_at' => now()->toDateString(), 'location_id' => $admin->location_id,
            'reason' => StockAdjustment::REASON_CORRECTION,
            'notes' => 'Koreksi admin',
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'new_quantity' => 4]],
        ])->assertRedirect(route('inventory.adjustments.index'));
        $this->assertSame(4.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertDatabaseHas('stock_adjustments', ['created_by' => $admin->id, 'reason' => StockAdjustment::REASON_CORRECTION]);
        $cashier = User::factory()->create([
            'business_id' => $admin->business_id,
            'location_id' => $admin->location_id,
        ]);
        StockAdjustment::query()->create([
            'business_id' => $admin->business_id, 'location_id' => $admin->location_id,
            'number' => 'ADJ-CASHIER', 'reason' => StockAdjustment::REASON_DAMAGED,
            'created_by' => $cashier->id, 'completed_at' => now(),
        ]);
        $this->actingAs($admin)->get(route('inventory.adjustments.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('adjustments.data', 2)
            ->where('adjustments.data', fn ($rows): bool => collect($rows)->contains(
                fn (array $row): bool => $row['created_by'] === $cashier->name,
            )));
        $this->actingAs($admin)->get(route('inventory.adjustments.index', ['search' => 'ADJ-CASHIER']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('adjustments.data', 1)->where('filters.search', 'ADJ-CASHIER'));

        StockAdjustment::query()->create([
            'business_id' => $admin->business_id, 'location_id' => $admin->location_id,
            'number' => 'ADJ-DRAFT', 'reason' => StockAdjustment::REASON_EXPIRED,
            'status' => StockAdjustment::STATUS_DRAFT, 'created_by' => $cashier->id,
        ]);
        $this->actingAs($admin)->get(route('inventory.adjustments.index', ['status' => 'draft']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('adjustments.data', 1)
            ->where('adjustments.data.0.number', 'ADJ-DRAFT')
            ->where('filters.status', 'draft'));
        $this->actingAs($admin)->get(route('inventory.adjustments.index', ['search' => 'kedaluwarsa']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('adjustments.data', 1)
            ->where('adjustments.data.0.number', 'ADJ-DRAFT'));

        $adjustment = StockAdjustment::query()->where('created_by', $admin->id)->firstOrFail();
        $this->actingAs($admin)->get(route('inventory.adjustments.show', $adjustment))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inventory/adjustments/Show')
            ->where('adjustment.number', $adjustment->number)
            ->where('adjustment.reason_label', 'Koreksi')
            ->where('adjustment.items.0.base_quantity', -6)
            ->where('adjustment.items.0.quantity_label', '6 '.$unit->name)
            ->where('adjustment.items.0.old_stock_label', '10')
            ->where('adjustment.items.0.new_stock_label', '4')
            ->has('adjustment.movements', 1));
        $this->actingAs($admin)->get(route('inventory.movements', ['type' => 'adjustment']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.reference_number', $adjustment->number)
            ->where('movements.data.0.reference_url', "/inventory/adjustments/{$adjustment->number}"));
    }

    public function test_admin_adjustment_sets_absolute_stock_for_increases_and_decreases(): void
    {
        $admin = User::factory()->admin()->create();
        $increased = $this->seedProduct([
            'name' => 'Produk Naik', 'sku' => 'UP-01', 'barcode' => '8991001', 'unit' => 'pcs',
            'cost_price' => 3000, 'selling_price' => 5000, 'stock_quantity' => 5,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $decreased = $this->seedProduct([
            'name' => 'Produk Turun', 'sku' => 'DOWN-01', 'barcode' => '8991002', 'unit' => 'pcs',
            'cost_price' => 4000, 'selling_price' => 6000, 'stock_quantity' => 12,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $increaseUnit = $increased->units()->where('is_base_unit', true)->firstOrFail();
        $decreaseUnit = $decreased->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($admin)->post(route('inventory.adjustments.store'), [
            'adjusted_at' => now()->toDateString(), 'location_id' => $admin->location_id,
            'reason' => StockAdjustment::REASON_CORRECTION,
            'items' => [
                ['product_id' => $increased->id, 'product_unit_id' => $increaseUnit->id, 'new_quantity' => 9],
                ['product_id' => $decreased->id, 'product_unit_id' => $decreaseUnit->id, 'new_quantity' => 3],
            ],
        ])->assertRedirect(route('inventory.adjustments.index'));

        $this->assertSame(9.0, (float) InventoryBalance::query()->where('product_id', $increased->id)->value('quantity'));
        $this->assertSame(3.0, (float) InventoryBalance::query()->where('product_id', $decreased->id)->value('quantity'));
        $adjustment = StockAdjustment::query()->latest('id')->with('items')->firstOrFail();
        $this->assertSame(4.0, (float) $adjustment->items->firstWhere('product_id', $increased->id)->base_quantity);
        $this->assertSame(-9.0, (float) $adjustment->items->firstWhere('product_id', $decreased->id)->base_quantity);
    }

    public function test_adjustment_posts_to_the_chosen_outlet_and_records_the_chosen_date(): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 03:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        [$branch, $branchStock] = $this->branch($admin);
        $product = $this->seedProduct([
            'name' => 'Air Mineral', 'sku' => 'AIR-02', 'barcode' => '8990002', 'unit' => 'pcs',
            'cost_price' => 3000, 'selling_price' => 5000, 'stock_quantity' => 10,
            'minimum_stock' => 2, 'is_active' => true,
        ]);
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($admin)->get(route('inventory.adjustments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('locations', 2)
                ->where('defaults.adjusted_at', '2026-10-10')
                ->where('defaults.location_id', (string) $admin->location_id));
        $this->actingAs($admin)->getJson(route('inventory.products.search', ['location_id' => $branch->id, 'ids' => [$product->id]]))
            ->assertOk()->assertJsonPath('data.0.stock', 0);

        $this->actingAs($admin)->post(route('inventory.adjustments.store'), [
            'adjusted_at' => '2026-10-08', 'location_id' => $branch->id, 'reason' => StockAdjustment::REASON_CORRECTION,
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'new_quantity' => 3]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('inventory.adjustments.index'));

        $adjustment = StockAdjustment::query()->latest('id')->firstOrFail();
        $this->assertSame($branch->id, $adjustment->location_id);
        $this->assertSame('08 Oct 2026', $adjustment->adjusted_date_formatted);
        $this->assertSame(3.0, (float) InventoryBalance::withoutGlobalScopes()->where('inventory_location_id', $branchStock->id)->value('quantity'));
        $this->assertSame(10.0, (float) InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->where('location_id', $admin->location_id)->value('quantity'));
        $this->actingAs($admin)->getJson(route('inventory.products.search', ['location_id' => $branch->id, 'ids' => [$product->id]]))
            ->assertJsonPath('data.0.stock', 3);

        $this->actingAs($admin)->get(route('inventory.adjustments.index', ['from' => '2026-10-08', 'to' => '2026-10-08']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('adjustments.data', 1)
                ->where('adjustments.data.0.adjusted_date_formatted', '08 Oct 2026')
                ->where('filters.from', '2026-10-08'));
        $this->actingAs($admin)->get(route('inventory.adjustments.index', ['from' => '2026-10-09']))
            ->assertInertia(fn (Assert $page) => $page->has('adjustments.data', 0));
        $this->actingAs($admin)->get(route('inventory.adjustments.show', $adjustment))
            ->assertInertia(fn (Assert $page) => $page->where('adjustment.adjusted_at', '08 Oct 2026'));
    }

    public function test_adjustment_rejects_future_dates_and_outlets_outside_the_active_one_for_limited_staff(): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 03:00:00', 'UTC'));
        $manager = User::factory()->manager()->create();
        [$branch] = $this->branch($manager);
        $manager->locations()->attach($branch->id);
        $product = $this->seedProduct([
            'name' => 'Air Mineral', 'sku' => 'AIR-03', 'barcode' => '8990003', 'unit' => 'pcs',
            'cost_price' => 3000, 'selling_price' => 5000, 'stock_quantity' => 10,
            'minimum_stock' => 2, 'is_active' => true,
        ]);
        $line = ['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'new_quantity' => 3];

        $this->actingAs($manager)->get(route('inventory.adjustments.create'))
            ->assertInertia(fn (Assert $page) => $page->has('locations', 1)->where('locations.0.value', (string) $manager->location_id));
        $this->actingAs($manager)->post(route('inventory.adjustments.store'), [
            'adjusted_at' => '2026-10-10', 'location_id' => $branch->id, 'reason' => StockAdjustment::REASON_CORRECTION, 'items' => [$line],
        ])->assertSessionHasErrors('location_id');
        $this->actingAs($manager)->post(route('inventory.adjustments.store'), [
            'adjusted_at' => '2026-10-11', 'location_id' => $manager->location_id, 'reason' => StockAdjustment::REASON_CORRECTION, 'items' => [$line],
        ])->assertSessionHasErrors(['adjusted_at' => 'Tanggal penyesuaian tidak boleh melewati hari ini.']);
        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_operation_lists_show_local_times(): void
    {
        $admin = User::factory()->admin()->create();
        $this->travelTo(Carbon::parse('2026-10-08 18:30:00', 'UTC'));
        $scope = ['business_id' => $admin->business_id, 'location_id' => $admin->location_id];
        StockAdjustment::query()->create([...$scope, 'number' => 'ADJ-1', 'reason' => StockAdjustment::REASON_DAMAGED, 'created_by' => $admin->id, 'completed_at' => now()]);
        StockReceiving::query()->create([...$scope, 'number' => 'RCV-1', 'received_at' => '2026-10-08 17:00:00', 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE, 'status' => StockReceiving::STATUS_DRAFT, 'created_by' => $admin->id]);

        $this->actingAs($admin)->get(route('inventory.adjustments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('adjustments.data.0.created_date_formatted', '09 Oct 2026')
                ->where('adjustments.data.0.created_time_formatted', '01:30')
                ->where('adjustments.data.0.location_code', $admin->location->code));
        $this->actingAs($admin)->get(route('stock-receivings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('receivings.data.0.received_date_formatted', '09 Oct 2026')
                ->where('receivings.data.0.created_date_formatted', '09 Oct 2026')
                ->where('receivings.data.0.created_time_formatted', '01:30')
                ->where('receivings.data.0.location_name', $admin->location->name)
                ->where('receivings.data.0.location_code', $admin->location->code));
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
}
