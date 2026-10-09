<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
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
            'reason' => StockAdjustment::REASON_CORRECTION,
            'notes' => 'Koreksi admin',
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 4]],
        ])->assertRedirect(route('inventory.adjustments.index'));
        $this->assertSame(14.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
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

    }

    public function test_operation_lists_show_local_times(): void
    {
        $admin = User::factory()->admin()->create();
        $this->travelTo(Carbon::parse('2026-10-08 18:30:00', 'UTC'));
        $scope = ['business_id' => $admin->business_id, 'location_id' => $admin->location_id];
        StockAdjustment::query()->create([...$scope, 'number' => 'ADJ-1', 'reason' => StockAdjustment::REASON_DAMAGED, 'created_by' => $admin->id, 'completed_at' => now()]);
        StockReceiving::query()->create([...$scope, 'number' => 'RCV-1', 'received_at' => '2026-10-08 17:00:00', 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE, 'status' => StockReceiving::STATUS_DRAFT, 'created_by' => $admin->id]);

        $this->actingAs($admin)->get(route('inventory.adjustments.index'))
            ->assertInertia(fn (Assert $page) => $page->where('adjustments.data.0.completed_at', '09/10/2026 01:30'));
        $this->actingAs($admin)->get(route('stock-receivings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('receivings.data.0.received_at', '09/10/2026')
                ->where('receivings.data.0.recorded_at', 'Dibuat 09/10/2026 01:30'));
    }
}
