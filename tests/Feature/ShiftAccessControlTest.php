<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShiftAccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_cannot_checkout_or_move_cash_on_another_cashiers_shift(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $product = $this->product();
        $this->actingAs($owner)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($other)->postJson(route('pos.checkout'), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'quantity' => 1]],
            'discount' => 0,
            'payment_method' => Sale::PAYMENT_CASH,
            'amount_received' => 15000,
        ])->assertUnprocessable()->assertJsonValidationErrorFor('shift');

        $this->actingAs($other)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_IN,
            'amount' => 10000,
            'reason' => 'Tambahan kas',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('shift');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_manager_cannot_access_or_close_a_cashiers_shift(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $this->actingAs($owner)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($other)->get(route('store-operations.index'))
            ->assertInertia(fn (Assert $page) => $page->where('openShift', null));
        $this->actingAs($manager)->get(route('store-operations.index'))->assertForbidden();

        $this->actingAs($manager)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 100000,
            'closing_notes' => 'Percobaan manager.',
        ])->assertForbidden();
        $this->assertDatabaseHas('cashier_shifts', ['user_id' => $owner->id, 'status' => CashierShift::STATUS_OPEN]);

        $this->actingAs($owner)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 100000,
        ])->assertOk();
        $this->assertDatabaseHas('cashier_shifts', ['user_id' => $owner->id, 'status' => CashierShift::STATUS_CLOSED]);
    }

    public function test_open_shift_reserves_the_pos_machine_until_it_is_closed(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->assertDatabaseHas('cashier_shifts', ['user_id' => $first->id, 'active_machine_key' => 'pos-machine:1']);
        $this->actingAs($second)->postJson(route('store-operations.open'), ['opening_balance' => 100000])
            ->assertUnprocessable();
        $this->actingAs($first)->postJson(route('store-operations.close'), ['closing_counted_balance' => 100000])->assertOk();
        $this->actingAs($second)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->assertDatabaseHas('cashier_shifts', ['user_id' => $second->id, 'active_machine_key' => 'pos-machine:1']);
    }

    private function product(): Product
    {
        return Product::create([
            'name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'barcode' => '8991001001',
            'unit' => 'pcs', 'cost_price' => 9000, 'selling_price' => 12500,
            'stock_quantity' => 10, 'minimum_stock' => 2, 'is_active' => true,
        ]);
    }
}
