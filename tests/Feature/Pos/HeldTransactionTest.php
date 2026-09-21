<?php

namespace Tests\Feature\Pos;

use App\Models\HeldTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeldTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_can_hold_and_recall_complete_cart_state(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $unit = $product->units()->firstOrFail();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->postJson(route('pos.held-transactions.store'), [
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 2,
                'discount_mode' => 'amount',
                'discount_value' => 1000,
                'discount_reason' => 'Kemasan rusak',
            ]],
            'receipt_discount' => [
                'mode' => 'percent',
                'value' => 10,
                'reason' => null,
            ],
            'payment' => [
                'method' => 'qris',
                'reference' => 'QR-DRAFT-01',
                'amount_received' => null,
            ],
        ])->assertCreated()
            ->assertJsonPath('held_transaction.status', HeldTransaction::STATUS_HELD)
            ->assertJsonPath('held_transaction.item_count', 2)
            ->assertJsonPath('held_transaction.total', 21600);

        $heldTransaction = HeldTransaction::query()->firstOrFail();
        $this->assertSame('percent', $heldTransaction->cart_state['receipt_discount']['mode']);
        $this->assertSame('qris', $heldTransaction->cart_state['payment']['method']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $product->refresh()->stock_quantity);

        $this->actingAs($user)->getJson(route('pos.held-transactions.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.held_by', $user->name)
            ->assertJsonMissingPath('data.0.cart_state');

        $this->actingAs($user)->postJson(route('pos.held-transactions.recall', $heldTransaction))
            ->assertOk()
            ->assertJsonPath('held_transaction.status', HeldTransaction::STATUS_RECALLED)
            ->assertJsonPath('held_transaction.cart_state.items.0.discount_value', 1000)
            ->assertJsonPath('held_transaction.cart_state.receipt_discount.value', 10)
            ->assertJsonPath('held_transaction.cart_state.payment.reference', 'QR-DRAFT-01');

        $this->assertDatabaseHas('held_transactions', [
            'id' => $heldTransaction->id,
            'status' => HeldTransaction::STATUS_RECALLED,
            'recalled_by_user_id' => $user->id,
        ]);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('activity_log', ['description' => 'Transaksi di-Hold']);
        $this->assertDatabaseHas('activity_log', ['description' => 'Transaksi di-Recall']);
    }

    public function test_recalled_transaction_cannot_be_recalled_twice(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $heldTransaction = $this->hold($user, $product);

        $this->actingAs($user)->postJson(route('pos.held-transactions.recall', $heldTransaction))->assertOk();
        $this->actingAs($user)->postJson(route('pos.held-transactions.recall', $heldTransaction))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('held_transaction');
    }

    public function test_holding_and_listing_require_an_open_shift(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $unit = $product->units()->firstOrFail();

        $payload = $this->payload($product, $unit->id);
        $this->actingAs($user)->postJson(route('pos.held-transactions.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('shift');
        $this->actingAs($user)->getJson(route('pos.held-transactions.index'))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('shift');
    }

    private function hold(User $user, Product $product): HeldTransaction
    {
        $unit = $product->units()->firstOrFail();
        $this->actingAs($user)->postJson(route('pos.held-transactions.store'), $this->payload($product, $unit->id))->assertCreated();

        return HeldTransaction::query()->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function payload(Product $product, int $unitId): array
    {
        return [
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unitId,
                'barcode' => '8991001001',
                'quantity' => 1,
                'discount_mode' => 'amount',
                'discount_value' => 0,
                'discount_reason' => null,
            ]],
            'receipt_discount' => ['mode' => 'amount', 'value' => 0, 'reason' => null],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => null],
        ];
    }

    private function createProduct(): Product
    {
        $category = ProductCategory::create(['name' => 'Makanan', 'slug' => 'makanan', 'is_active' => true]);

        return Product::create([
            'product_category_id' => $category->id,
            'name' => 'Biskuit Kelapa',
            'sku' => 'BSK-001',
            'barcode' => '8991001001',
            'unit' => 'pcs',
            'cost_price' => 9000,
            'selling_price' => 12500,
            'stock_quantity' => 10,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);
    }
}
