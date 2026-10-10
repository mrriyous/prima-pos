<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\StockOpnameAssignmentItem;
use App\Models\StockOpnameLocation;
use App\Models\User;
use App\Services\Inventory\CashierStockOpnameService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockOpnameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockOpnameTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_campaign_can_freeze_zero_stock_products_across_multiple_locations(): void
    {
        $admin = User::factory()->admin()->create();
        $secondLocation = Location::query()->create([
            'business_id' => $admin->business_id, 'name' => 'Cabang Dua', 'code' => 'CBG-02',
            'timezone_offset' => 420, 'is_active' => true,
        ]);
        $secondInventory = InventoryLocation::query()->create([
            'business_id' => $admin->business_id, 'location_id' => $secondLocation->id,
            'name' => 'Gudang Cabang Dua', 'code' => 'INV-CBG-02', 'type' => 'store',
            'is_default' => true, 'is_active' => true,
        ]);
        $firstCashier = User::factory()->create(['business_id' => $admin->business_id, 'location_id' => $admin->location_id]);
        $secondCashier = User::factory()->create(['business_id' => $admin->business_id, 'location_id' => $secondLocation->id]);
        $product = $this->seedProduct([
            'name' => 'Produk Nol', 'sku' => 'ZERO-01', 'barcode' => '8990000', 'unit' => 'pcs',
            'cost_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 0,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        InventoryBalance::withoutGlobalScopes()->create([
            'business_id' => $admin->business_id,
            'location_id' => $secondLocation->id,
            'inventory_location_id' => $secondInventory->id,
            'product_id' => $product->id,
            'quantity' => 0,
            'average_cost' => 1000,
            'stock_value' => 0,
        ]);
        $service = app(StockOpnameService::class);
        $campaign = $service->saveDraft($admin, [
            'name' => 'Dua Cabang', 'notes' => null,
            'location_ids' => [$admin->location_id, $secondLocation->id],
            'scope_type' => 'products', 'product_ids' => [$product->id], 'category_ids' => [],
            'include_subcategories' => false, 'assignment_mode' => 'automatic',
            'assignment_plan' => [
                ['location_id' => $admin->location_id, 'cashier_ids' => [$firstCashier->id], 'assignments' => []],
                ['location_id' => $secondLocation->id, 'cashier_ids' => [$secondCashier->id], 'assignments' => []],
            ],
            'scheduled_at' => null,
        ]);
        $service->publish($admin, $campaign);
        $number = 'SO-'.now()->format('Ymd').'-0001';
        $this->assertSame($number, $campaign->number);

        $this->actingAs($admin)->get(route('inventory.opnames.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/opnames/Index')
                ->where('campaigns.data.0.number', $number)
                ->where('campaigns.data.0.name', 'Dua Cabang')
                ->where('campaigns.data.0.scheduled_date_formatted', null)
                ->where('campaigns.data.0.location_name', '2 lokasi')
                ->where('campaigns.data.0.product_count', 2)
                ->where('campaigns.data.0.counted_label', '0 dihitung')
                ->where('campaigns.data.0.created_by', $admin->name)
                ->where('campaigns.data.0.created_time_formatted', $campaign->created_time_formatted));
        $this->actingAs($admin)->get(route('inventory.opnames.index', ['search' => 'TIDAK-ADA']))
            ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 0));
        $this->actingAs($admin)->get(route('inventory.opnames.show', $campaign))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/opnames/Show')
                ->where('campaign.number', $number)
                ->has('reviewItems.data', 1)
                ->where('reviewItems.per_page', 100)
                ->where('reviewItems.data.0.intervening', 0)
                ->where('reviewItems.data.0.count_status_label', 'Belum Dihitung')
                ->where('reviewItems.data.0.counted_label', null)
                ->where('locationRuns.0.status_label', 'Siap Dihitung')
                ->where('locationRuns.0.assignments.0.status_label', 'Belum Dimulai')
                ->where('campaign.audit_logs', fn ($logs): bool => collect($logs)->pluck('action_label')->contains('Campaign dipublikasikan')));

        $limitedManager = User::factory()->manager()->create([
            'business_id' => $admin->business_id,
            'location_id' => $admin->location_id,
            'assigned_to_all_locations' => false,
        ]);
        $secondRun = $campaign->locations()->where('location_id', $secondLocation->id)->firstOrFail();
        $this->actingAs($limitedManager)->get(route('inventory.opnames.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('campaigns.data', 1)
                ->where('campaigns.data.0.location_name', $admin->location->name)
                ->where('campaigns.data.0.location_code', $admin->location->code));
        $this->actingAs($limitedManager)->get(route('inventory.opnames.show', $campaign))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('locationRuns', 1)
                ->where('locationRuns.0.location_id', $admin->location_id));
        $this->actingAs($limitedManager)->post(route('inventory.opnames.approve', $secondRun))->assertForbidden();

        $this->assertCount(2, $campaign->fresh()->locations);
        $this->assertSame([0.0, 0.0], $campaign->locations()->with('items')->get()->map(fn ($run): float => (float) $run->items->firstOrFail()->system_qty_snapshot)->all());
        $this->assertSame(2, $campaign->locations()->withCount('assignments')->get()->sum('assignments_count'));
    }

    public function test_campaign_freezes_assignments_and_only_approval_posts_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create([
            'business_id' => $admin->business_id,
            'location_id' => $admin->location_id,
        ]);
        $replacement = User::factory()->create([
            'business_id' => $admin->business_id,
            'location_id' => $admin->location_id,
        ]);
        $first = $this->seedProduct([
            'name' => 'Air Mineral', 'sku' => 'AIR-01', 'barcode' => '8990001', 'unit' => 'pcs',
            'cost_price' => 3000, 'selling_price' => 5000, 'stock_quantity' => 10,
            'minimum_stock' => 2, 'is_active' => true,
        ]);
        $second = $this->seedProduct([
            'name' => 'Kopi', 'sku' => 'KOPI-01', 'barcode' => '8990002', 'unit' => 'pcs',
            'cost_price' => 2000, 'selling_price' => 4000, 'stock_quantity' => 4,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $service = app(StockOpnameService::class);
        $campaign = $service->saveDraft($admin, [
            'name' => 'Stock Opname Oktober 2026', 'notes' => 'Hitung rak depan',
            'location_ids' => [$admin->location_id], 'scope_type' => 'products',
            'product_ids' => [$first->id, $second->id], 'category_ids' => [],
            'include_subcategories' => false, 'assignment_mode' => 'automatic',
            'assignment_plan' => [['location_id' => $admin->location_id, 'cashier_ids' => [$cashier->id], 'assignments' => []]],
            'scheduled_at' => null,
        ]);
        $service->publish($admin, $campaign);

        $run = $campaign->fresh()->locations()->firstOrFail();
        $assignment = $run->assignments()->with('items.opnameItem')->firstOrFail();
        $this->assertCount(2, $assignment->items);
        $this->assertSame(10.0, (float) $run->items()->where('product_id', $first->id)->value('system_qty_snapshot'));
        try {
            app(CashierStockOpnameService::class)->submit($cashier, $assignment);
            $this->fail('An assignment with unknown counts must not be submitted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Semua produk', $exception->getMessage());
        }
        $service->reassign($admin, $assignment, $replacement->id);
        $assignment = $assignment->fresh('items.opnameItem');
        $this->assertSame($replacement->id, $assignment->cashier_id);
        $this->assertDatabaseHas('stock_opname_audit_logs', ['action' => 'assignment_reassigned', 'entity_id' => $assignment->id]);

        $unit = $first->units()->where('is_base_unit', true)->firstOrFail();
        $entry = $assignment->items->first(fn (StockOpnameAssignmentItem $item): bool => $item->opnameItem->product_id === $first->id);
        app(CashierStockOpnameService::class)->setQuantity($replacement, $assignment, $entry, $unit, 7, 1);
        $secondUnit = $second->units()->where('is_base_unit', true)->firstOrFail();
        $secondEntry = $assignment->items->first(fn (StockOpnameAssignmentItem $item): bool => $item->opnameItem->product_id === $second->id);
        app(CashierStockOpnameService::class)->exclude($replacement, $assignment, $secondEntry, 'Kemasan tidak dapat diakses', 1);
        app(CashierStockOpnameService::class)->submit($replacement, $assignment);

        $this->assertSame(10.0, (float) InventoryBalance::query()->where('product_id', $first->id)->value('quantity'));
        $this->assertSame(StockOpnameLocation::STATUS_PENDING_REVIEW, $run->refresh()->status);

        try {
            app(InventoryService::class)->adjustByDelta($admin, $first, app(InventoryService::class)->defaultLocation(), $unit, 1, 'Koreksi');
            $this->fail('Stock-changing operations must be blocked during an active opname.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->getMessage());
        }

        $service->approve($admin, $run);
        $this->assertSame(7.0, (float) InventoryBalance::query()->where('product_id', $first->id)->value('quantity'));
        $this->assertSame(4.0, (float) InventoryBalance::query()->where('product_id', $second->id)->value('quantity'));
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'stock_opname',
            'reference_type' => $run->getMorphClass(),
            'reference_id' => $run->id,
            'idempotency_key' => "stock-opname:{$run->id}:{$first->id}",
        ]);
        $movement = InventoryTransaction::query()->where('type', 'stock_opname')->firstOrFail();
        $this->assertSame($campaign->number, $movement->reference_number);
        $this->assertSame("/inventory/stock-opnames/{$campaign->number}?location_run={$run->id}", $movement->reference_url);

        $service->approve($admin, $run->fresh());
        $this->assertSame(1, $run->morphMany(InventoryTransaction::class, 'reference')->count());
    }

    public function test_recount_replaces_the_prior_round_instead_of_summing_it(): void
    {
        $admin = User::factory()->admin()->create();
        $firstCashier = User::factory()->create(['business_id' => $admin->business_id, 'location_id' => $admin->location_id]);
        $secondCashier = User::factory()->create(['business_id' => $admin->business_id, 'location_id' => $admin->location_id]);
        $product = $this->seedProduct([
            'name' => 'Susu', 'sku' => 'SUSU-01', 'barcode' => '8991001', 'unit' => 'pcs',
            'cost_price' => 5000, 'selling_price' => 7000, 'stock_quantity' => 10,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $service = app(StockOpnameService::class);
        $campaign = $service->saveDraft($admin, [
            'name' => 'Recount', 'notes' => null, 'location_ids' => [$admin->location_id],
            'scope_type' => 'products', 'product_ids' => [$product->id], 'category_ids' => [],
            'include_subcategories' => false, 'assignment_mode' => 'automatic',
            'assignment_plan' => [['location_id' => $admin->location_id, 'cashier_ids' => [$firstCashier->id], 'assignments' => []]],
            'scheduled_at' => null,
        ]);
        $service->publish($admin, $campaign);
        $run = $campaign->fresh()->locations()->firstOrFail();
        $assignment = $run->assignments()->with('items')->firstOrFail();
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $counter = app(CashierStockOpnameService::class);
        $counter->setQuantity($firstCashier, $assignment, $assignment->items->first(), $unit, 0, 1);
        $counter->submit($firstCashier, $assignment);

        $item = $run->items()->firstOrFail();
        $service->requestRecount($admin, $run->fresh(), [$item->id], $secondCashier->id);
        $recount = $run->assignments()->where('round_number', 2)->with('items')->firstOrFail();
        $counter->setQuantity($secondCashier, $recount, $recount->items->first(), $unit, 9, 1);
        $counter->submit($secondCashier, $recount);
        $service->approve($admin, $run->fresh());

        $this->assertSame(9.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }
}
