<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostShortfall;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Inventory\InventoryCostingPolicyService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockReceivingService;
use App\Services\Sales\SaleReturnService;
use App\Services\Sales\SaleStockProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class InventoryCostingIntegrationTest extends TestCase
{
    use OperatesCashierShifts, RefreshDatabase;

    public function test_receiving_allocates_delivery_and_pending_sale_uses_policy_at_posting(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Costed', 'sku' => 'COST', 'cost_price' => 8000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $unit = $product->units()->firstOrFail();
        $inventory = app(InventoryService::class);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $unit, 10, 8000, deliveryCost: 10000);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $unit, 5, 11000, deliveryCost: 5000);
        $sale = $this->checkout($this->openShift($user), $product, 12, 240000);
        $this->assertNull($sale->items->first()->costing_method);
        $this->assertSame('pending', $sale->items->first()->costing_status);
        app(InventoryCostingPolicyService::class)->change($user, 'fifo');
        $processor = app(SaleStockProcessor::class);
        $this->assertSame(1, $processor->process($sale));
        $item = $sale->items()->firstOrFail();
        $this->assertSame('fifo', $item->costing_method);
        $this->assertSame('final', $item->costing_status);
        $this->assertEquals(102000, $item->merchandise_cost_total);
        $this->assertEquals(12000, $item->delivery_cost_total);
        $this->assertEquals(114000, $item->cost_total);
        $this->assertEquals(36000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        app(InventoryCostingPolicyService::class)->change($user, 'mav');
        $this->assertSame(0, $processor->process($sale));
        $this->assertSame('fifo', $item->fresh()->costing_method);
        $this->assertSame(2, InventoryCostLayer::query()->count());
    }

    public function test_completed_receiving_retains_supplier_price_and_allocates_header_charge(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Freight', 'sku' => 'FRT', 'cost_price' => 10000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $service = app(StockReceivingService::class);
        $draft = $service->createDraft($user, ['received_at' => now()->toDateTimeString(), 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE, 'delivery_cost' => 20000, 'items' => [['product_id' => $product->id, 'unit_id' => $product->units()->value('id'), 'quantity' => 10, 'unit_cost' => 10000]]]);
        $completed = $service->complete($user, $draft);
        $this->assertEquals(10000, $completed->items->first()->unit_cost);
        $this->assertEquals(20000, $completed->items->first()->allocated_delivery_cost);
        $this->assertEquals(120000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $this->assertSame('Rp 120.000', $completed->landed_total_label);
    }

    public function test_negative_sale_is_provisional_until_receipt_settles_it(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Late', 'sku' => 'LATE', 'cost_price' => 10000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $sale = $this->checkout($this->openShift($user), $product, 2, 40000);
        app(SaleStockProcessor::class)->process($sale);
        $this->assertSame('provisional', $sale->items()->first()->costing_status);
        $inventory = app(InventoryService::class);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $product->units()->first(), 3, 12000, deliveryCost: 3000);
        $this->assertSame('final', $sale->items()->first()->costing_status);
        $this->assertEquals(0, InventoryCostShortfall::query()->sum('remaining_quantity'));
        $this->assertEquals(13000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $this->assertDatabaseHas('inventory_transaction_lines', ['base_quantity' => 0, 'merchandise_cost_total' => -4000, 'delivery_cost_total' => -2000, 'total_cost' => -6000]);
    }

    public function test_fifo_returns_reverse_original_layer_components_after_policy_change(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Return', 'sku' => 'RET', 'cost_price' => 8000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $inventory = app(InventoryService::class);
        $unit = $product->units()->first();
        app(InventoryCostingPolicyService::class)->change($user, 'fifo');
        $inventory->receive($user, $product, $inventory->defaultLocation(), $unit, 2, 8000, deliveryCost: 2000);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $unit, 2, 11000, deliveryCost: 4000);
        $shift = $this->openShift($user);
        $sale = $this->checkout($shift, $product, 3, 60000);
        app(SaleStockProcessor::class)->process($sale);
        app(InventoryCostingPolicyService::class)->change($user, 'mav');
        $refund = app(SaleReturnService::class)->refund($user, $sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 3, 'disposition' => 'sellable', 'reason' => 'customer_request']], 'Return', processingShiftId: $shift->id, approver: $user, refundMethod: 'cash', approvalMethod: 'manager_account');
        $returned = $refund->items()->first();
        $this->assertSame('fifo', $returned->costing_method);
        $this->assertEquals(27000, $returned->merchandise_cost_total);
        $this->assertEquals(4000, $returned->delivery_cost_total);
        $this->assertEquals(44000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $this->artisan('inventory:reconcile-costs', ['business' => $user->business_id])->assertSuccessful();
    }

    public function test_return_cancels_uncovered_stock_before_a_later_receipt(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Uncovered', 'sku' => 'UNC', 'cost_price' => 10000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $shift = $this->openShift($user);
        $sale = $this->checkout($shift, $product, 2, 40000);
        app(SaleStockProcessor::class)->process($sale);
        app(SaleReturnService::class)->refund($user, $sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'sellable', 'reason' => 'customer_request']], 'Return before receipt', processingShiftId: $shift->id, approver: $user, refundMethod: 'cash', approvalMethod: 'manager_account');
        $this->assertEquals(-1, InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertEquals(1, InventoryCostShortfall::query()->sum('remaining_quantity'));
        $inventory = app(InventoryService::class);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $product->units()->first(), 2, 12000, deliveryCost: 2000);
        $this->assertEquals(13000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $refund = app(SaleReturnService::class)->refund($user, $sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'sellable', 'reason' => 'customer_request']], 'Return after receipt', processingShiftId: $shift->id, approver: $user, refundMethod: 'cash', approvalMethod: 'manager_account');
        $this->assertEquals(13000, $refund->items()->first()->cost_total);
        $this->assertEquals(26000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $this->artisan('inventory:reconcile-costs', ['business' => $user->business_id])->assertSuccessful();
    }

    public function test_report_separates_freight_and_includes_settlement_corrections_once(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Report', 'sku' => 'RPT', 'cost_price' => 10000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $shift = $this->openShift($user);
        $sale = $this->checkout($shift, $product, 2, 40000);
        app(SaleStockProcessor::class)->process($sale);
        $inventory = app(InventoryService::class);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $product->units()->first(), 3, 12000, deliveryCost: 3000);
        $this->checkout($shift, $product, 1, 20000);
        $today = $sale->local_date->format('Y-m-d');
        $response = $this->actingAs($user)->get(route('reports.show', ['reportSlug' => 'gross-profit', 'from' => $today, 'to' => $today]));
        $response->assertOk();
        $kpis = collect($response->viewData('page')['props']['payload']['kpis'])->keyBy('key');
        $this->assertEquals(24000, $kpis['merchandise_cost']['value_raw']);
        $this->assertEquals(2000, $kpis['delivery_cost']['value_raw']);
        $this->assertEquals(26000, $kpis['net_cost']['value_raw']);
        $this->assertEquals(14000, $kpis['gross_profit']['value_raw']);
        $this->assertEquals(60000, $kpis['all_net_sales']['value_raw']);
        $this->assertEquals(1, $kpis['pending_cost_items']['value_raw']);
    }

    public function test_unsellable_provisional_return_cannot_reuse_a_later_settled_cost_portion(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->seedProduct(['name' => 'Disposed', 'sku' => 'DSP', 'cost_price' => 10000, 'selling_price' => 20000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $shift = $this->openShift($user);
        $sale = $this->checkout($shift, $product, 2, 40000);
        app(SaleStockProcessor::class)->process($sale);
        $returns = app(SaleReturnService::class);
        $returns->refund($user, $sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'damaged', 'reason' => 'damaged']], 'Damaged', processingShiftId: $shift->id, approver: $user, refundMethod: 'cash', approvalMethod: 'manager_account');
        $inventory = app(InventoryService::class);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $product->units()->first(), 1, 12000, deliveryCost: 1000);
        $inventory->receive($user, $product, $inventory->defaultLocation(), $product->units()->first(), 1, 14000, deliveryCost: 1000);
        $refund = $returns->refund($user, $sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 1, 'disposition' => 'sellable', 'reason' => 'customer_request']], 'Sellable', processingShiftId: $shift->id, approver: $user, refundMethod: 'cash', approvalMethod: 'manager_account');
        $this->assertEquals(15000, $refund->items()->first()->cost_total);
        $this->assertEquals(15000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
        $this->artisan('inventory:reconcile-costs', ['business' => $user->business_id])->assertSuccessful();
    }
}
