<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryCostAllocation;
use App\Models\InventoryCostLayer;
use App\Models\InventoryLayerValueAdjustment;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\CostAllocation;
use App\Services\Inventory\InventoryCostingPolicyService;
use App\Services\Inventory\LayerCostingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContinuousCostLayersTest extends TestCase
{
    use RefreshDatabase;

    public function test_fifo_and_mav_recognize_different_costs_without_losing_receipt_layers(): void
    {
        foreach (['fifo' => [102000, 12000, 33000], 'mav' => [108000, 12000, 27000]] as $method => $expected) {
            $user = User::factory()->manager()->create();
            $product = Product::create(['business_id' => $user->business_id, 'name' => $method, 'sku' => $method, 'cost_price' => 0, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
            $balance = InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
            $policy = app(InventoryCostingPolicyService::class)->change($user, $method);
            DB::transaction(function () use ($user, $balance, $policy, $expected): void {
                $engine = app(LayerCostingEngine::class);
                $engine->receive($balance, $this->line($user), 100000, 8000000, 1000000);
                $engine->receive($balance, $this->line($user), 50000, 5500000, 500000);
                $result = $engine->issue($balance, $this->line($user), $policy, 120000);
                $this->assertSame($expected[0] * 100, $result['merchandise']);
                $this->assertSame($expected[1] * 100, $result['delivery']);
                $layers = InventoryCostLayer::withoutGlobalScopes()->where('inventory_balance_id', $balance->id)->orderBy('id')->get();
                $this->assertCount(2, $layers);
                $this->assertSame(0.0, (float) $layers[0]->remaining_quantity);
                $this->assertSame(3.0, (float) $layers[1]->remaining_quantity);
                $this->assertSame((float) $expected[2], (float) $layers[1]->merchandise_value);
                $this->assertSame(55000.0, (float) $layers[1]->original_merchandise_value);
            });
        }
    }

    public function test_method_switch_keeps_layers_and_fifo_consumes_mav_adjusted_values(): void
    {
        $user = User::factory()->manager()->create();
        $product = Product::create(['business_id' => $user->business_id, 'name' => 'Switch', 'sku' => 'SW', 'cost_price' => 0, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $balance = InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->firstOrFail();
        $policies = app(InventoryCostingPolicyService::class);
        $mav = $policies->change($user, 'mav');
        DB::transaction(function () use ($user, $balance, $mav): void {
            $engine = app(LayerCostingEngine::class);
            $engine->receive($balance, $this->line($user), 100000, 8000000, 1000000);
            $engine->receive($balance, $this->line($user), 50000, 5500000, 500000);
            $engine->issue($balance, $this->line($user), $mav, 120000);
        });
        $ids = InventoryCostLayer::withoutGlobalScopes()->pluck('id')->all();
        $fifo = $policies->change($user, 'fifo');
        $this->assertSame($ids, InventoryCostLayer::withoutGlobalScopes()->pluck('id')->all());
        DB::transaction(function () use ($user, $balance, $fifo): void {
            $result = app(LayerCostingEngine::class)->issue($balance, $this->line($user), $fifo, 30000);
            $this->assertSame(2700000, $result['merchandise']);
            $this->assertSame(300000, $result['delivery']);
        });
        $this->assertSame(0.0, (float) InventoryCostLayer::withoutGlobalScopes()->sum('merchandise_value'));
        $this->assertSame(0.0, (float) InventoryCostLayer::withoutGlobalScopes()->sum('remaining_quantity'));
        $this->assertSame(3, InventoryCostAllocation::withoutGlobalScopes()->count());
        $this->assertSame(1, InventoryLayerValueAdjustment::withoutGlobalScopes()->count());
        $this->assertSame($fifo->id, $policies->change($user, 'fifo')->id);
    }

    public function test_delivery_allocation_preserves_every_minor_unit(): void
    {
        $this->assertSame([1, 0, 0], CostAllocation::split(1, [1, 1, 1]));
        $this->assertSame([1500000, 1500000], CostAllocation::split(3000000, [10000000, 10000000]));
        $this->assertSame(123456, array_sum(CostAllocation::split(123456, [13, 29, 41])));
        $this->assertSame([50000000000000, 50000000000000], CostAllocation::split(100000000000000, [100000000000, 100000000000]));
        for ($amount = 0; $amount < 100; $amount++) {
            foreach ([1, 3, 17, 99] as $basis) {
                $this->assertSame((int) round($amount * 37 / $basis), CostAllocation::proportion($amount, 37, $basis));
            }
        }
    }

    private function line(User $user): InventoryTransactionLine
    {
        $transaction = InventoryTransaction::create(['business_id' => $user->business_id, 'transaction_number' => 'TEST-'.str()->uuid(), 'type' => 'stock_receipt', 'user_id' => $user->id, 'occurred_at' => now()]);

        return $transaction->lines()->create(['product_id' => 1, 'quantity' => 0, 'base_quantity' => 0, 'unit_cost' => 0, 'total_cost' => 0, 'balance_quantity_after' => 0, 'average_cost_after' => 0]);
    }
}
