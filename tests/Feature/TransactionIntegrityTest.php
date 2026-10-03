<?php

namespace Tests\Feature;

use App\Models\PosMachine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class TransactionIntegrityTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_replaying_the_same_checkout_only_creates_one_sale_and_one_stock_issue(): void
    {
        $product = $this->product();
        $shift = $this->openShift(User::factory()->create());

        $first = $this->checkout($shift, $product, 2, 30000, idempotencyKey: 'replayed-receipt');
        $second = $this->checkout($shift, $product, 2, 30000, idempotencyKey: 'replayed-receipt');
        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('invoice_sequences', 1);
        $this->assertDatabaseCount('inventory_transactions', 1);
        $this->assertSame(8, $product->refresh()->stock_quantity);
    }

    public function test_an_idempotency_key_cannot_be_reused_for_a_different_payment(): void
    {
        $product = $this->product();
        $shift = $this->openShift(User::factory()->create());
        $this->checkout($shift, $product, 2, 30000, idempotencyKey: 'reused-receipt');

        $this->assertRejected('idempotency_key', fn () => $this->checkout($shift, $product, 1, 30000, idempotencyKey: 'reused-receipt'));

        $this->assertDatabaseCount('sales', 1);
    }

    public function test_daily_invoice_sequence_assigns_distinct_numbers(): void
    {
        $product = $this->product();
        $shift = $this->openShift(User::factory()->create());

        $first = $this->checkout($shift, $product, 2, 30000);
        $second = $this->checkout($shift, $product, 2, 30000);

        $this->assertStringEndsWith('-0001', $first->invoice_number);
        $this->assertStringEndsWith('-0002', $second->invoice_number);
        $this->assertDatabaseHas('invoice_sequences', ['current_value' => 2]);
    }

    public function test_only_managers_can_process_returns(): void
    {
        $cashier = User::factory()->create();
        [$sale, $item] = $this->completedSale();

        $this->actingAs($cashier)->post(route('sales.returns.store', $sale), [
            'reason' => 'Kemasan barang rusak.',
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'disposition' => 'sellable']],
        ])->assertForbidden();

        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_partial_return_restores_original_cost_stock_and_cash_balance(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item, $product] = $this->completedSale();

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Satu kemasan rusak.',
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'disposition' => 'sellable']],
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_PARTIALLY_REFUNDED,
            'refunded_amount' => 12500,
        ]);
        $this->assertDatabaseHas('sale_return_items', [
            'sale_item_id' => $item->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'disposition' => 'sellable',
            'refund_amount' => 12500,
            'unit_cost' => 9000,
        ]);
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'sale_return']);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'base_quantity' => 1,
            'unit_cost' => 9000,
        ]);
        $this->assertSame(9, $product->refresh()->stock_quantity);
        $this->assertSame(112500.0, $sale->shift->fresh()->expected_balance);
    }

    public function test_return_quantity_cannot_exceed_the_remaining_sold_quantity(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item, $product] = $this->completedSale();
        $payload = [
            'reason' => 'Barang dikembalikan pelanggan.',
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'disposition' => 'sellable']],
        ];
        $this->actingAs($manager)->post(route('sales.returns.store', $sale), $payload)->assertRedirect();

        $payload['items'][0]['quantity'] = 2;
        $this->actingAs($manager)->from(route('sales.show', $sale))->post(route('sales.returns.store', $sale), $payload)
            ->assertRedirect(route('sales.show', $sale))
            ->assertSessionHasErrors('items');

        $this->assertSame(9, $product->refresh()->stock_quantity);
        $this->assertDatabaseCount('sale_returns', 1);
    }

    public function test_damaged_return_is_refunded_without_becoming_sellable_stock(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item, $product] = $this->completedSale();

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Kemasan rusak dan tidak layak dijual.',
            'items' => [[
                'sale_item_id' => $item->id,
                'quantity' => 1,
                'disposition' => 'damaged',
            ]],
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseHas('sale_return_items', [
            'sale_item_id' => $item->id,
            'quantity' => 1,
            'disposition' => 'damaged',
        ]);
        $this->assertSame(8, $product->refresh()->stock_quantity);
        $this->assertDatabaseMissing('inventory_transactions', ['type' => 'sale_return']);
    }

    public function test_returning_every_item_marks_the_sale_as_fully_refunded(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item, $product] = $this->completedSale();

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Pesanan pelanggan dibatalkan.',
            'items' => [['sale_item_id' => $item->id, 'quantity' => 2, 'disposition' => 'sellable']],
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_REFUNDED,
            'refunded_amount' => 25000,
        ]);
        $this->assertSame(10, $product->refresh()->stock_quantity);
    }

    public function test_manager_can_void_a_sale_during_its_original_shift(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item, $product] = $this->completedSale();

        $this->actingAs($manager)->post(route('sales.void', $sale), [
            'reason' => 'Transaksi terinput dua kali.',
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'status' => Sale::STATUS_VOIDED,
            'refunded_amount' => 25000,
        ]);
        $this->assertDatabaseHas('sale_returns', ['sale_id' => $sale->id, 'type' => 'void']);
        $this->assertSame(10, $product->refresh()->stock_quantity);
        $this->assertSame(100000.0, $sale->shift->fresh()->expected_balance);
    }

    public function test_void_uses_the_sales_own_shift_when_another_machine_is_open(): void
    {
        $manager = User::factory()->manager()->create();
        $otherMachine = PosMachine::create(['name' => 'Kasir belakang', 'code' => 'POS-02', 'is_active' => true]);
        $this->openShift(User::factory()->create(), machine: $otherMachine);
        [$sale] = $this->completedSale();

        $this->actingAs($manager)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page->where('sale.can_void', true));
        $this->actingAs($manager)->post(route('sales.void', $sale), ['reason' => 'Salah input.'])
            ->assertRedirect(route('sales.show', $sale))
            ->assertSessionHasNoErrors();

        $this->assertSame(Sale::STATUS_VOIDED, $sale->refresh()->status);
    }

    public function test_sales_detail_exposes_return_limits_and_audit_timeline(): void
    {
        $manager = User::factory()->manager()->create();
        [$sale, $item] = $this->completedSale();
        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Satu barang tidak sesuai.',
            'items' => [['sale_item_id' => $item->id, 'quantity' => 1, 'disposition' => 'sellable']],
        ]);

        $this->actingAs($manager)->get(route('sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.status', Sale::STATUS_PARTIALLY_REFUNDED)
                ->where('sale.items.0.returned_quantity', 1)
                ->where('sale.items.0.returnable_quantity', 1)
                ->where('sale.returns.0.reason', 'Satu barang tidak sesuai.')
                ->where('sale.can_return', true)
                ->where('sale.can_void', false));
    }

    /** @return array{Sale, SaleItem, Product} */
    private function completedSale(): array
    {
        $product = $this->product();
        $sale = $this->checkout($this->openShift(User::factory()->create()), $product, 2, 30000);
        $this->artisan('sales:process-stock')->assertSuccessful();

        return [$sale, $sale->items()->firstOrFail(), $product];
    }

    private function product(): Product
    {
        return $this->seedProduct([
            'name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'barcode' => '8991001001',
            'unit' => 'pcs', 'cost_price' => 9000, 'selling_price' => 12500,
            'stock_quantity' => 10, 'minimum_stock' => 2, 'is_active' => true,
        ]);
    }
}
