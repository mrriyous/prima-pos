<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\HeldTransaction;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierHeldTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_holds_a_price_snapshot_and_recall_returns_it(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $cashier = $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $unit = $product->units()->firstOrFail();

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $this->payload($product, $unit->id))
            ->assertCreated()
            ->assertJsonPath('held_transaction.status', HeldTransaction::STATUS_HELD)
            ->assertJsonPath('held_transaction.item_count', 2)
            ->assertJsonPath('held_transaction.total', 17100)
            ->assertJsonPath('held_transaction.held_by', $cashier->name);

        $held = HeldTransaction::query()->firstOrFail();
        $this->assertSame(1, $held->cart_state['version']);
        $this->assertSame(10000, $held->cart_state['items'][0]['product']['price']);
        $this->assertSame(12500.0, (float) $unit->activeRetailPrice()?->amount);

        $this->withHeaders($headers)
            ->getJson('/api/cashier/held-transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.cart_state');

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions/'.$held->id.'/recall')
            ->assertOk()
            ->assertJsonPath('held_transaction.status', HeldTransaction::STATUS_RECALLED)
            ->assertJsonPath('held_transaction.cart_state.items.0.product.price', 10000)
            ->assertJsonPath('held_transaction.cart_state.receipt_discount.value', 10);

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions/'.$held->id.'/recall')
            ->assertOk()
            ->assertJsonPath('held_transaction.cart_state.items.0.discount_reason', 'Kemasan rusak');

        $this->assertDatabaseHas('held_transactions', [
            'id' => $held->id,
            'status' => HeldTransaction::STATUS_RECALLED,
            'recalled_by_user_id' => $cashier->id,
        ]);
    }

    public function test_grosir_line_is_held_at_its_wholesale_price_and_recalled_as_grosir(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $payload = $this->payload($product, $product->units()->firstOrFail()->id);
        $payload['items'][0]['product']['wholesale_price'] = 9000;
        $payload['items'][0]['price_type'] = 'wholesale';

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $payload)
            ->assertCreated()
            ->assertJsonPath('held_transaction.total', 15300);

        $held = HeldTransaction::query()->firstOrFail();
        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions/'.$held->id.'/recall')
            ->assertOk()
            ->assertJsonPath('held_transaction.cart_state.items.0.price_type', 'wholesale')
            ->assertJsonPath('held_transaction.cart_state.items.0.product.wholesale_price', 9000);
    }

    public function test_price_override_survives_hold_and_recall_as_a_price(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $payload = $this->payload($product, $product->units()->firstOrFail()->id);
        $payload['items'][0]['price_override'] = 8000;

        $heldId = $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $payload)
            ->assertCreated()
            ->assertJsonPath('held_transaction.total', 13500)
            ->json('held_transaction.id');

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions/'.$heldId.'/recall')
            ->assertOk()
            ->assertJsonPath('held_transaction.cart_state.items.0.price_override', 8000)
            ->assertJsonPath('held_transaction.cart_state.items.0.discount_value', 1000);
    }

    public function test_repeating_the_same_client_hold_id_does_not_create_another_row(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $payload = $this->payload($product, $product->units()->firstOrFail()->id);

        $this->withHeaders($headers)->postJson('/api/cashier/held-transactions', $payload)->assertCreated();
        $this->withHeaders($headers)->postJson('/api/cashier/held-transactions', $payload)->assertOk();

        $this->assertDatabaseCount('held_transactions', 1);
    }

    public function test_hold_and_list_require_an_open_shift(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $product = $this->product();

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $this->payload($product, $product->units()->firstOrFail()->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('shift');
        $this->withHeaders($headers)
            ->getJson('/api/cashier/held-transactions')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('shift');
    }

    public function test_another_machine_cannot_recall_the_hold(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $created = $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $this->payload($product, $product->units()->firstOrFail()->id))
            ->assertCreated();
        $heldId = $created->json('held_transaction.id');

        $other = PosMachine::create([
            'business_id' => $machine->business_id,
            'location_id' => $machine->location_id,
            'name' => 'Kasir belakang',
            'code' => 'POS-02',
            'is_active' => true,
        ]);
        $otherToken = 'ppd_other-device-token';
        $other->update([
            'device_token_hash' => hash('sha256', $otherToken),
            'device_token_hint' => substr($otherToken, -8),
            'device_installation_hash' => hash('sha256', 'other-installation-id-000000000000001'),
            'device_assigned_at' => now(),
        ]);
        $this->cashier($other, 'Kasir02');
        $otherHeaders = [
            'X-POS-Machine' => $other->code,
            'X-Device-Token' => $otherToken,
            'X-Device-ID' => 'other-installation-id-000000000000001',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->loginAs($other, $otherToken, 'Kasir02'),
        ];
        $this->withHeaders($otherHeaders)->postJson('/api/cashier/shifts/open', ['opening_balance' => 50000])->assertOk();

        $this->withHeaders($otherHeaders)
            ->postJson('/api/cashier/held-transactions/'.$heldId.'/recall')
            ->assertNotFound();
        $this->assertDatabaseHas('held_transactions', [
            'id' => $heldId,
            'status' => HeldTransaction::STATUS_HELD,
        ]);
    }

    public function test_another_cashier_cannot_recall_a_cart_already_taken(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $opened = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $product = $this->product();
        $heldId = $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $this->payload($product, $product->units()->firstOrFail()->id))
            ->assertCreated()
            ->json('held_transaction.id');
        $this->withHeaders($headers)->postJson('/api/cashier/held-transactions/'.$heldId.'/recall')->assertOk();
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/'.$opened->json('shift.id').'/close', [
            'counted_cash' => 100000,
        ])->assertOk();

        $this->cashier($machine, 'Kasir02');
        $second = $this->cashierHeaders($machine, $token, 'Kasir02');
        $this->withHeaders($second)->postJson('/api/cashier/shifts/open', ['opening_balance' => 50000])->assertOk();
        $this->withHeaders($second)
            ->postJson('/api/cashier/held-transactions/'.$heldId.'/recall')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('held_transaction');
    }

    public function test_inactive_product_keeps_the_hold_and_old_rows_are_hidden(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $cashier = $this->cashier($machine, 'Kasir01');
        $headers = $this->cashierHeaders($machine, $token);
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $heldId = $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions', $this->payload($product, $unit->id))
            ->assertCreated()
            ->json('held_transaction.id');
        $unit->update(['is_active' => false]);

        $this->withHeaders($headers)
            ->postJson('/api/cashier/held-transactions/'.$heldId.'/recall')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('held_transaction');
        $this->assertDatabaseHas('held_transactions', [
            'id' => $heldId,
            'status' => HeldTransaction::STATUS_HELD,
        ]);

        HeldTransaction::create([
            'business_id' => $machine->business_id,
            'location_id' => $machine->location_id,
            'pos_machine_id' => $machine->id,
            'cashier_shift_id' => $shiftId,
            'held_by_user_id' => $cashier->id,
            'status' => HeldTransaction::STATUS_HELD,
            'cart_state' => ['items' => []],
            'item_count' => 1,
            'total' => 1000,
            'held_at' => now(),
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/cashier/held-transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $heldId);
    }

    private function cashier(PosMachine $machine, string $username): User
    {
        return User::factory()->create([
            'username' => $username,
            'business_id' => $machine->business_id,
            'location_id' => $machine->location_id,
        ]);
    }

    /** @return array{PosMachine, string} */
    private function configuredMachine(): array
    {
        $business = Business::create([
            'name' => 'Toko Utama',
            'slug' => 'toko-utama',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Toko Utama',
            'code' => 'UTAMA',
            'is_active' => true,
        ]);
        app(SubscriptionService::class)->startTrial($business);
        $machine = PosMachine::create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'name' => 'Kasir depan',
            'code' => 'POS-01',
            'is_active' => true,
        ]);
        $token = 'ppd_test-device-token';
        $machine->update([
            'device_token_hash' => hash('sha256', $token),
            'device_token_hint' => substr($token, -8),
            'device_installation_hash' => hash('sha256', 'test-installation-id-0000000000000001'),
            'device_assigned_at' => now(),
        ]);

        return [$machine, $token];
    }

    /** @return array<string, string> */
    private function cashierHeaders(PosMachine $machine, string $token, string $username = 'Kasir01'): array
    {
        return [
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $token,
            'X-Device-ID' => 'test-installation-id-0000000000000001',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->loginAs($machine, $token, $username),
        ];
    }

    private function loginAs(PosMachine $machine, string $deviceToken, string $username): string
    {
        return (string) $this->withHeaders([
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $deviceToken,
            'X-Device-ID' => $machine->code === 'POS-02'
                ? 'other-installation-id-000000000000001'
                : 'test-installation-id-0000000000000001',
            'Accept' => 'application/json',
        ])->postJson('/api/cashier/login', [
            'username' => $username,
            'password' => 'password',
            'pos_machine_number' => $machine->code,
        ])->assertOk()->json('token');
    }

    private function product(): Product
    {
        $category = ProductCategory::create(['name' => 'Makanan', 'slug' => 'makanan', 'is_active' => true]);

        return $this->seedProduct([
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

    /** @return array<string, mixed> */
    private function payload(Product $product, int $unitId): array
    {
        return [
            'client_hold_id' => 'hold-client-0001',
            'items' => [[
                'product' => [
                    'product_id' => $product->id,
                    'product_unit_id' => $unitId,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'unit_name' => 'Pcs',
                    'unit_abbreviation' => 'pcs',
                    'barcode' => '8991001001',
                    'price' => 10000,
                    'stock' => 10,
                    'updated_at' => '2026-09-28T00:00:00Z',
                    'unit_conversion' => 1,
                ],
                'quantity' => 2,
                'discount_mode' => 'amount',
                'discount_value' => 1000,
                'discount_reason' => 'Kemasan rusak',
            ]],
            'receipt_discount' => [
                'mode' => 'percent',
                'value' => 10,
                'reason' => '',
            ],
        ];
    }
}
