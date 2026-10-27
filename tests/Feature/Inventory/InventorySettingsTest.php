<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryCostingPolicy;
use App\Models\InventoryCostLayer;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventorySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_can_switch_after_receiving_without_changing_layers(): void
    {
        $manager = User::factory()->admin()->create();
        $product = $this->seedProduct(['name' => 'Settings', 'sku' => 'SET', 'cost_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $inventory = app(InventoryService::class);
        $inventory->receive($manager, $product, $inventory->defaultLocation(), $product->units()->first(), 2, 1000);
        $before = InventoryCostLayer::query()->first()->getAttributes();
        $this->actingAs($manager)->patch(route('inventory-settings.update'), ['method' => 'fifo'])->assertSessionHasNoErrors()->assertRedirect(route('inventory-settings.edit'));
        $this->assertDatabaseHas('inventory_costing_policies', ['method' => 'fifo', 'ended_at' => null]);
        $this->assertSame($before, InventoryCostLayer::query()->first()->getAttributes());
        $this->patch(route('inventory-settings.update'), ['method' => 'fifo'])->assertSessionHasNoErrors();
        $this->assertSame(2, InventoryCostingPolicy::query()->count());
        $this->patch(route('inventory-settings.update'), ['method' => 'invalid'])->assertSessionHasErrors('method');
        $this->get(route('inventory-settings.edit'))->assertOk();
    }

    public function test_cashiers_cannot_change_or_view_accounting_settings(): void
    {
        $this->actingAs(User::factory()->create())->get(route('inventory-settings.edit'))->assertForbidden();
        $this->patch(route('inventory-settings.update'), ['method' => 'fifo'])->assertForbidden();
    }
}
