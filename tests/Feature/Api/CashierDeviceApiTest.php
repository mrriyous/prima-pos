<?php

namespace Tests\Feature\Api;

use App\Models\PosMachine;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierDeviceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_a_device_token_that_is_only_stored_as_a_hash(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = $this->machine();

        $response = $this->actingAs($admin)
            ->postJson(route('pos-machines.device-token.rotate', $machine))
            ->assertOk()
            ->assertJsonStructure(['token', 'hint']);

        $token = $response->json('token');
        $this->assertStringStartsWith('ppd_', $token);
        $this->assertNotSame($token, $machine->refresh()->device_token_hash);
        $this->assertSame(hash('sha256', $token), $machine->device_token_hash);
        $this->assertDatabaseHas('activity_log', ['description' => 'Token perangkat Mesin POS diganti']);
    }

    public function test_health_check_requires_a_matching_machine_and_device_token(): void
    {
        [$machine, $token] = $this->configuredMachine();

        $this->getJson('/api/health')->assertUnauthorized();
        $this->withHeaders($this->deviceHeaders($machine, 'wrong-token'))
            ->getJson('/api/health')
            ->assertUnauthorized();
        $this->withHeaders($this->deviceHeaders($machine, $token))
            ->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('pos_machine.code', 'POS-01');
    }

    public function test_cashier_login_is_bound_to_the_authenticated_device(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);

        $response = $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/login', [
                'username' => 'kasir01',
                'password' => 'password',
                'pos_machine_number' => 'POS-01',
            ])
            ->assertOk()
            ->assertJsonPath('user.id', $cashier->id)
            ->assertJsonStructure(['token', 'expires_at', 'user', 'shift']);

        $this->assertStringStartsWith('pps_', $response->json('token'));
        $this->assertDatabaseHas('cashier_api_sessions', [
            'user_id' => $cashier->id,
            'pos_machine_id' => $machine->id,
            'revoked_at' => null,
        ]);
    }

    public function test_authenticated_device_can_export_lookup_and_sync_an_offline_sale_idempotently(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];

        $export = $this->withHeaders($headers)
            ->get('/api/cashier/products/export')
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8');
        $this->assertStringContainsString('"product_unit_id":'.$unit->id, $export->streamedContent());
        $this->assertStringContainsString('"sku":"BSK-001"', $export->streamedContent());
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query=8991001001')
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $unit->id)
            ->assertJsonPath('product.price', 12500);

        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $payload = [
            'client_receipt_id' => 'POS01-123456-abcdef',
            'shift_id' => $shiftId,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 2,
                'discount_mode' => 'percent',
                'discount_value' => 10,
                'discount_reason' => 'Promo tablet',
            ]],
            'discount' => ['mode' => 'amount', 'value' => 1000, 'reason' => 'Voucher'],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 30000],
        ];

        $first = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonStructure(['sale_id', 'invoice_number']);
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonPath('sale_id', $first->json('sale_id'));

        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', [
            'id' => $first->json('sale_id'),
            'payment_method' => Sale::PAYMENT_CASH,
            'subtotal' => 25000,
            'item_discount_amount' => 2500,
            'receipt_discount_amount' => 1000,
            'total' => 21500,
        ]);
    }

    /** @return array{PosMachine, string} */
    private function configuredMachine(): array
    {
        $machine = $this->machine();
        $token = 'ppd_test-device-token';
        $machine->update([
            'device_token_hash' => hash('sha256', $token),
            'device_token_hint' => substr($token, -8),
            'device_token_rotated_at' => now(),
        ]);

        return [$machine, $token];
    }

    private function machine(): PosMachine
    {
        return PosMachine::create(['name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true]);
    }

    /** @return array<string, string> */
    private function deviceHeaders(PosMachine $machine, string $token): array
    {
        return ['X-POS-Machine' => $machine->code, 'X-Device-Token' => $token, 'Accept' => 'application/json'];
    }

    private function login(PosMachine $machine, string $deviceToken): string
    {
        return (string) $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/login', [
                'username' => 'Kasir01',
                'password' => 'password',
                'pos_machine_number' => $machine->code,
            ])->assertOk()->json('token');
    }

    private function product(): Product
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
