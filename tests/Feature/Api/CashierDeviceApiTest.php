<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\CashierApiSession;
use App\Models\CashierShift;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReceipt;
use App\Models\SaleReturnItem;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Catalog\ProductUnitService;
use App\Services\Inventory\StockOpnameService;
use App\Services\Sales\SaleReturnService;
use App\Services\Subscription\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $this->assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{8}$/', $token);
        $this->assertSame(substr($token, -4), $response->json('hint'));
        $this->assertSame('Token ••••'.substr($token, -4), $machine->refresh()->device_token_label);
        $this->assertNotSame($token, $machine->device_token_hash);
        $this->assertSame(hash('sha256', $token), $machine->device_token_hash);
        $this->assertNull($machine->device_token_expires_at);
        $this->assertDatabaseHas('activity_log', ['subject_type' => PosMachine::class, 'subject_id' => $machine->id, 'event' => 'updated', 'causer_id' => $admin->id]);
        $this->assertFalse(DB::table('activity_log')
            ->where('subject_type', PosMachine::class)
            ->where('subject_id', $machine->id)
            ->where('properties', 'like', '%device_token_hash%')
            ->exists());
    }

    public function test_short_device_token_is_accepted_in_lowercase(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = $this->machine();
        $token = (string) $this->actingAs($admin)
            ->postJson(route('pos-machines.device-token.rotate', $machine))
            ->assertOk()
            ->json('token');

        $this->postJson('/api/device/assign', [
            'token' => ' '.strtolower($token).' ',
            'installation_id' => 'lowercase-installation-id-000000001',
        ])->assertOk()->assertJsonPath('pos_machine.code', 'POS-01');

        $this->withHeaders([
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => strtolower($token),
            'X-Device-ID' => 'lowercase-installation-id-000000001',
        ])->getJson('/api/health')->assertOk();
    }

    public function test_repeated_invalid_device_tokens_are_throttled(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $invalid = [...$this->deviceHeaders($machine, $token), 'X-Device-Token' => 'WRONG234'];

        for ($i = 0; $i < 30; $i++) {
            $this->withHeaders($invalid)->getJson('/api/health')->assertUnauthorized();
        }

        $this->withHeaders($invalid)->getJson('/api/health')
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_attempts');
        $this->withHeaders($this->deviceHeaders($machine, $token))->getJson('/api/health')
            ->assertStatus(429);
    }

    public function test_device_token_can_only_be_assigned_to_one_installation(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = $this->machine();
        $token = (string) $this->actingAs($admin)
            ->postJson(route('pos-machines.device-token.rotate', $machine))
            ->assertOk()
            ->json('token');

        $this->postJson('/api/device/assign', [
            'token' => $token,
            'installation_id' => 'first-installation-id-000000000001',
        ])->assertOk()->assertJsonPath('pos_machine.code', 'POS-01');

        $this->postJson('/api/device/assign', [
            'token' => $token,
            'installation_id' => 'second-installation-id-00000000002',
        ])->assertStatus(409)->assertJsonPath('code', 'device_already_assigned');
    }

    public function test_health_can_validate_an_unassigned_rotated_token(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = $this->machine();
        $token = (string) $this->actingAs($admin)
            ->postJson(route('pos-machines.device-token.rotate', $machine))
            ->assertOk()
            ->json('token');

        $this->withHeaders([
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $token,
            'X-Device-ID' => 'validation-installation-id-000000001',
        ])->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('pos_machine.code', 'POS-01');

        $this->assertNull($machine->refresh()->device_installation_hash);
        $this->assertNull($machine->device_last_used_at);

        $machine->update(['is_active' => false]);
        $this->withHeaders([
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $token,
            'X-Device-ID' => 'validation-installation-id-000000001',
        ])->getJson('/api/health')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'device_assignment_invalid');
    }

    public function test_health_rejects_a_deleted_machine_even_if_its_token_hash_remains(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $headers = $this->deviceHeaders($machine, $token);

        $machine->delete();

        $this->withHeaders($headers)
            ->getJson('/api/health')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'device_assignment_invalid');
    }

    public function test_revoking_device_access_closes_shift_and_cashier_session(): void
    {
        $admin = User::factory()->admin()->create();
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()->json('shift.id');

        $this->actingAs($admin)
            ->deleteJson(route('pos-machines.device-token.revoke', $machine))
            ->assertOk();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'close_method' => CashierShift::CLOSE_ACCESS_REVOKED,
            'closing_notes' => 'Akses perangkat Mesin POS dicabut oleh admin.',
        ]);
        $this->assertNotNull(CashierApiSession::query()->where('token_hash', hash('sha256', $sessionToken))->value('revoked_at'));
        $this->withHeaders($headers)->getJson('/api/health')->assertUnauthorized();
    }

    public function test_expired_cashier_session_closes_its_open_shift(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()->json('shift.id');
        CashierApiSession::query()
            ->where('token_hash', hash('sha256', $sessionToken))
            ->update(['expires_at' => now()->subMinute()]);

        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query=kopi')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'cashier_session_invalid');

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'closing_notes' => 'Sesi kasir sudah kedaluwarsa.',
        ]);
    }

    public function test_changing_device_connection_ends_session_and_closes_shift(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 75000])
            ->assertOk()->json('shift.id');

        $this->withHeaders($headers)
            ->postJson('/api/cashier/session/end-for-device-change')
            ->assertOk();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'closing_notes' => 'Koneksi perangkat diubah dari aplikasi kasir.',
        ]);
        $this->assertNotNull(CashierApiSession::query()->where('token_hash', hash('sha256', $sessionToken))->value('revoked_at'));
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

    public function test_legacy_device_expiry_no_longer_invalidates_the_token(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $machine->update(['device_token_expires_at' => now()->subMinute()]);

        $this->withHeaders($this->deviceHeaders($machine, $token))
            ->getJson('/api/health')
            ->assertOk()
            ->assertJsonMissingPath('expires_at');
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
            ->assertJsonPath('store_code', 'UTAMA')
            ->assertJsonStructure(['token', 'expires_at', 'user', 'store_code', 'shift']);

        $this->assertStringStartsWith('pps_', $response->json('token'));
        $this->assertDatabaseHas('cashier_api_sessions', [
            'user_id' => $cashier->id,
            'pos_machine_id' => $machine->id,
            'revoked_at' => null,
        ]);
    }

    public function test_restricted_machine_only_accepts_assigned_cashiers(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $assigned = User::factory()->create(['username' => 'Kasir02']);
        $machine->update(['assigned_users_only' => true]);
        $machine->users()->sync([$assigned->id]);

        $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/login', [
                'username' => 'Kasir01',
                'password' => 'password',
                'pos_machine_number' => 'POS-01',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.username.0', 'Akun ini tidak memiliki akses ke Kasir depan. Hubungi admin toko.');

        $this->loginAs($machine, $deviceToken, 'Kasir02');
    }

    public function test_removing_cashier_access_signs_them_out_of_the_machine(): void
    {
        $admin = User::factory()->admin()->create();
        [$machine, $deviceToken] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $assigned = User::factory()->create(['username' => 'Kasir02']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => $machine->name,
            'code' => $machine->code,
            'location_id' => $machine->location_id,
            'assigned_users_only' => true,
            'user_ids' => [$assigned->id],
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasNoErrors();

        $this->assertNotNull(CashierApiSession::query()->where('token_hash', hash('sha256', $sessionToken))->value('revoked_at'));
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query=kopi')
            ->assertUnauthorized();
    }

    public function test_cashier_with_open_shift_keeps_machine_access_until_shift_is_closed(): void
    {
        $admin = User::factory()->admin()->create();
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['name' => 'Siti', 'username' => 'Kasir01']);
        $other = User::factory()->create(['username' => 'Kasir02']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()->json('shift.id');

        $this->actingAs($admin)->putJson(route('pos-machines.update', $machine), [
            'name' => $machine->name,
            'code' => $machine->code,
            'location_id' => $machine->location_id,
            'assigned_users_only' => true,
            'user_ids' => [$other->id],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'user_ids' => 'Siti masih memiliki Shift berjalan di mesin ini. Tutup Shift dulu sebelum mencabut aksesnya.',
        ]);

        $this->assertFalse($machine->refresh()->assigned_users_only);
        $this->assertDatabaseHas('cashier_shifts', ['id' => $shiftId, 'user_id' => $cashier->id, 'status' => CashierShift::STATUS_OPEN]);
        $this->assertNull(CashierApiSession::query()->where('token_hash', hash('sha256', $sessionToken))->value('revoked_at'));
    }

    public function test_authenticated_device_can_export_lookup_and_sync_an_offline_sale_idempotently(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        ProductBarcode::create([
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'barcode' => '123',
            'barcode_type' => 'internal',
            'is_primary' => false,
            'is_active' => true,
        ]);
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 5,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);
        ProductBarcode::create([
            'product_id' => $product->id,
            'product_unit_id' => $carton->id,
            'barcode' => '12300203020',
            'barcode_type' => 'internal',
            'is_primary' => true,
            'is_active' => true,
        ]);
        ProductPrice::create([
            'product_unit_id' => $carton->id,
            'amount' => 60000,
            'amount_wholesale' => 60000,
            'is_active' => true,
        ]);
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
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query=899100')
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $unit->id)
            ->assertJsonPath('product.barcode', '8991001001');
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query=123')
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $unit->id)
            ->assertJsonPath('product.barcode', '123');
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query=BSK')
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $unit->id);
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query=BSK')
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.product_unit_id', $unit->id)
            ->assertJsonPath('products.0.unit_conversion', 1)
            ->assertJsonPath('products.1.product_unit_id', $carton->id)
            ->assertJsonPath('products.1.unit_conversion', 5);
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query=123')
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.barcode', '123')
            ->assertJsonPath('products.0.price', 12500)
            ->assertJsonPath('products.1.barcode', '12300203020')
            ->assertJsonPath('products.1.price', 60000);
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query='.urlencode('kelapa  biskuit'))
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.product_unit_id', $unit->id);
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query='.urlencode('biskuit coklat'))
            ->assertOk()
            ->assertJsonCount(0, 'products');
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query='.urlencode('kelapa biskuit'))
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $unit->id);

        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $payload = [
            'client_receipt_id' => 'UTAMAPOS012609220001',
            'invoice_number' => 'UTAMAPOS012609220001',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'unit_price' => 12500,
                'quantity' => 11,
                'discount_mode' => 'percent',
                'discount_value' => 10,
                'discount_reason' => 'Promo tablet',
            ]],
            'discount' => ['mode' => 'amount', 'value' => 1000, 'reason' => 'Voucher'],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 140000],
        ];

        $first = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonStructure(['sale_id', 'invoice_number']);
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonPath('sale_id', $first->json('sale_id'));

        $saleId = $first->json('sale_id');
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'invoice_number' => 'UTAMAPOS012609220001',
            'cashier_username' => 'Kasir01',
            'location_code' => 'UTAMA',
            'gross_subtotal' => 137500,
            'subtotal' => 123750,
            'item_discount_amount' => 13750,
            'receipt_discount_amount' => 1000,
            'total' => 122750,
        ]);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Sale::class, 'subject_id' => $saleId, 'event' => 'created', 'causer_id' => $cashier->id]);
        $this->assertDatabaseCount('sale_payments', 1);
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $saleId,
            'method_code' => Sale::PAYMENT_CASH,
            'affects_cash_drawer' => true,
            'amount' => 122750,
            'amount_received' => 140000,
            'change_amount' => 17250,
        ]);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleId,
            'product_price_id' => $unit->activeRetailPrice()?->id,
            'unit_conversion' => 1,
            'quantity_in_base_unit' => 11,
            'stock_processed' => false,
            'unit_cost' => null,
            'costing_status' => 'pending',
        ]);
        $this->assertSame(10, $product->refresh()->stock_quantity);

        $this->artisan('sales:process-stock')->assertSuccessful();

        $this->assertSame(-1, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleId,
            'stock_processed' => true,
            'unit_cost' => 9000,
            'cost_total' => 99000,
        ]);
        $this->assertNotNull(Sale::query()->findOrFail($saleId)->items()->value('stock_processed_at'));

        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(-1, $product->refresh()->stock_quantity);

        ProductPrice::create([
            'product_unit_id' => $unit->id,
            'location_id' => $machine->location_id,
            'amount' => 13000,
            'amount_wholesale' => 13000,
            'is_active' => true,
        ]);
        $changedPricePayload = [
            ...$payload,
            'client_receipt_id' => 'UTAMAPOS012609220099',
            'invoice_number' => 'UTAMAPOS012609220099',
        ];
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $changedPricePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.unit_price']);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_sale_lines_charge_and_record_the_chosen_price_type(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->sole();
        $unit->prices()->update(['amount_wholesale' => 11000]);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];

        $this->withHeaders($headers)->getJson('/api/cashier/products/search?query=BSK')
            ->assertOk()
            ->assertJsonPath('products.0.price', 12500)
            ->assertJsonPath('products.0.wholesale_price', 11000);

        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $line = ['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 2, 'discount_mode' => 'amount', 'discount_value' => 0];
        $origin = ['shift_id' => $shiftId, 'cashier_id' => $cashier->id, 'occurred_at' => now()->subMinute()->toIso8601String()];

        $online = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin,
            'client_receipt_id' => 'UTAMAPOS012609220001',
            'items' => [[...$line, 'unit_price' => 11000, 'price_type' => 'wholesale']],
            'payments' => [['method' => 'cash', 'amount_received' => 22000]],
        ])->assertOk();
        $this->assertDatabaseHas('sale_items', ['sale_id' => $online->json('sale_id'), 'price_type' => 'wholesale', 'unit_price' => 11000, 'subtotal' => 22000]);

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin,
            'client_receipt_id' => 'UTAMAPOS012609220002',
            'items' => [[...$line, 'unit_price' => 12500, 'price_type' => 'wholesale']],
            'payments' => [['method' => 'cash', 'amount_received' => 25000]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.unit_price']);

        $offline = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin,
            'snapshot_version' => 1,
            'client_receipt_id' => 'UTAMAPOS012609220003',
            'invoice_number' => 'UTAMAPOS012609220003',
            'items' => [[
                ...$line, 'price_type' => 'wholesale', 'product_name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'unit' => 'pcs',
                'unit_price' => 11000, 'unit_conversion' => 1, 'quantity_in_base_unit' => 2, 'gross_subtotal' => 22000,
                'discount_amount' => 0, 'receipt_discount_amount' => 0, 'total_discount_amount' => 0, 'net_subtotal' => 22000,
            ]],
            'subtotal' => 22000,
            'item_discount' => 0,
            'discount' => ['mode' => 'amount', 'value' => 0, 'amount' => 0],
            'payments' => [['method' => 'cash', 'name' => 'Tunai', 'affects_cash_drawer' => true, 'field_snapshot' => [], 'amount' => 22000, 'amount_received' => 22000, 'change' => 0]],
            'total' => 22000,
            'receipt_text' => 'TOTAL Rp22.000',
        ])->assertOk();
        $this->assertDatabaseHas('sale_items', ['sale_id' => $offline->json('sale_id'), 'price_type' => 'wholesale', 'unit_price' => 11000]);

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin,
            'client_receipt_id' => 'UTAMAPOS012609220004',
            'items' => [[...$line, 'unit_price' => 11000, 'price_type' => 'grosir']],
            'payments' => [['method' => 'cash', 'amount_received' => 22000]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.price_type']);
    }

    public function test_price_override_preserves_real_price_without_creating_a_discount(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->sole();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $origin = ['shift_id' => $shiftId, 'cashier_id' => $cashier->id, 'occurred_at' => now()->subMinute()->toIso8601String()];
        $line = [
            'product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 2,
            'unit_price' => 10000, 'real_price' => 12500, 'is_price_override' => true,
            'discount_mode' => 'amount', 'discount_value' => 0,
        ];

        $online = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin, 'client_receipt_id' => 'UTAMAPOS012610090001',
            'items' => [$line], 'payments' => [['method' => 'cash', 'amount_received' => 20000]],
        ])->assertOk();
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $online->json('sale_id'), 'real_price' => 12500, 'unit_price' => 10000,
            'is_price_override' => true, 'subtotal' => 20000, 'discount_amount' => 0,
        ]);

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin, 'client_receipt_id' => 'UTAMAPOS012610090002',
            'items' => [[...$line, 'real_price' => 12000]],
            'payments' => [['method' => 'cash', 'amount_received' => 20000]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.unit_price']);

        $offlineLine = [
            ...$line, 'product_name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'unit' => 'pcs',
            'unit_conversion' => 1, 'quantity_in_base_unit' => 2, 'gross_subtotal' => 20000,
            'discount_amount' => 0, 'receipt_discount_amount' => 0, 'total_discount_amount' => 0,
            'net_subtotal' => 20000,
        ];
        $offline = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$origin, 'snapshot_version' => 1, 'client_receipt_id' => 'UTAMAPOS012610090003',
            'invoice_number' => 'UTAMAPOS012610090003', 'items' => [$offlineLine],
            'subtotal' => 20000, 'item_discount' => 0,
            'discount' => ['mode' => 'amount', 'value' => 0, 'amount' => 0],
            'payments' => [['method' => 'cash', 'name' => 'Tunai', 'affects_cash_drawer' => true, 'field_snapshot' => [], 'amount' => 20000, 'amount_received' => 20000, 'change' => 0]],
            'total' => 20000, 'receipt_text' => 'TOTAL Rp20.000',
        ])->assertOk();
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $offline->json('sale_id'), 'real_price' => 12500, 'unit_price' => 10000,
            'is_price_override' => true, 'discount_amount' => 0,
        ]);
    }

    public function test_sale_sync_accepts_split_payments_and_converts_units_to_base_quantity(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $carton = ProductUnit::create([
            'product_id' => $product->id,
            'name' => 'Karton',
            'abbreviation' => 'ctn',
            'conversion_quantity' => 5,
            'is_base_unit' => false,
            'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true,
            'is_active' => true,
        ]);
        ProductPrice::create(['product_unit_id' => $carton->id, 'amount' => 60000, 'amount_wholesale' => 60000, 'is_active' => true]);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');

        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS012609220002',
            'invoice_number' => 'UTAMAPOS012609220002',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $carton->id, 'quantity' => 2]],
            'payments' => [
                ['method' => 'qris', 'reference' => 'QR-1', 'fields' => ['referensi' => 'QR-1'], 'amount_received' => 100000],
                ['method' => 'cash', 'amount_received' => 50000],
            ],
        ])->assertOk()->json('sale_id');

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleId,
            'product_unit_id' => $carton->id,
            'unit_conversion' => 5,
            'quantity_in_base_unit' => 10,
            'stock_processed' => false,
        ]);
        $this->assertDatabaseHas('sale_payments', ['sale_id' => $saleId, 'method_code' => 'qris', 'amount' => 100000, 'reference' => 'QR-1']);
        $this->assertDatabaseHas('sale_payments', ['sale_id' => $saleId, 'method_code' => 'cash', 'amount' => 20000, 'amount_received' => 50000, 'change_amount' => 30000]);
        $this->assertSame('QRIS + Tunai', Sale::query()->findOrFail($saleId)->payment_label);

        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(0, $product->refresh()->stock_quantity);
    }

    public function test_snapshot_version_two_stores_subtotal_after_item_discounts(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $payload = [
            'snapshot_version' => 2,
            'client_receipt_id' => 'UTAMAPOS012610100001',
            'invoice_number' => 'UTAMAPOS012610100001',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id, 'product_unit_id' => $unit->id, 'product_name' => 'Biskuit Kelapa',
                'sku' => 'BSK-001', 'unit' => 'pcs', 'unit_price' => 12500, 'quantity' => 2, 'unit_conversion' => 1,
                'quantity_in_base_unit' => 2, 'gross_subtotal' => 25000, 'discount_mode' => 'amount', 'discount_value' => 1000,
                'discount_amount' => 1000, 'receipt_discount_amount' => 2000, 'total_discount_amount' => 3000, 'net_subtotal' => 22000,
            ]],
            'gross_subtotal' => 25000,
            'subtotal' => 24000,
            'item_discount' => 1000,
            'discount' => ['mode' => 'amount', 'value' => 2000, 'amount' => 2000],
            'payments' => [['method' => 'cash', 'name' => 'Tunai', 'affects_cash_drawer' => true, 'field_snapshot' => [], 'amount' => 22000, 'amount_received' => 22000, 'change' => 0]],
            'total' => 22000,
            'receipt_text' => 'Subtotal Rp 24.000',
        ];

        $first = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)->assertOk();
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonPath('sale_id', $first->json('sale_id'));
        $this->assertDatabaseHas('sales', [
            'id' => $first->json('sale_id'),
            'gross_subtotal' => 25000,
            'item_discount_amount' => 1000,
            'subtotal' => 24000,
            'receipt_discount_amount' => 2000,
            'discount' => 3000,
            'total' => 22000,
        ]);
        $this->withHeaders($headers)
            ->postJson("/api/cashier/shifts/{$shiftId}/z-report-preview", ['counted_cash' => 122000])
            ->assertOk()
            ->assertJsonPath('report.snapshot.gross_sales', 25000)
            ->assertJsonPath('report.snapshot.discounts', 3000)
            ->assertJsonPath('report.snapshot.sales', 22000);

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$payload,
            'client_receipt_id' => 'UTAMAPOS012610100002',
            'invoice_number' => 'UTAMAPOS012610100002',
            'subtotal' => 25000,
        ])->assertUnprocessable()->assertJsonValidationErrors(['subtotal']);
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...collect($payload)->except('gross_subtotal')->all(),
            'client_receipt_id' => 'UTAMAPOS012610100003',
            'invoice_number' => 'UTAMAPOS012610100003',
        ])->assertUnprocessable()->assertJsonValidationErrors(['gross_subtotal']);
    }

    public function test_weighed_product_syncs_a_decimal_quantity_and_moves_exact_stock(): void
    {
        $manager = User::factory()->manager()->create();
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $unit->update(['allows_decimal_quantity' => true]);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $payload = [
            'snapshot_version' => 2,
            'client_receipt_id' => 'UTAMAPOS012610110001',
            'invoice_number' => 'UTAMAPOS012610110001',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id, 'product_unit_id' => $unit->id, 'product_name' => 'Biskuit Kelapa',
                'sku' => 'BSK-001', 'unit' => 'pcs', 'unit_price' => 12500, 'quantity' => 1.333, 'unit_conversion' => 1,
                'quantity_in_base_unit' => 1.333, 'gross_subtotal' => 16663, 'discount_mode' => 'amount', 'discount_value' => 0,
                'discount_amount' => 0, 'receipt_discount_amount' => 0, 'total_discount_amount' => 0, 'net_subtotal' => 16663,
            ]],
            'gross_subtotal' => 16663,
            'subtotal' => 16663,
            'item_discount' => 0,
            'discount' => ['mode' => 'amount', 'value' => 0, 'amount' => 0],
            'payments' => [['method' => 'cash', 'name' => 'Tunai', 'affects_cash_drawer' => true, 'field_snapshot' => [], 'amount' => 16663, 'amount_received' => 20000, 'change' => 3337]],
            'total' => 16663,
            'receipt_text' => 'TOTAL Rp 16.663',
        ];

        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)->assertOk()->json('sale_id');
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)->assertOk()->assertJsonPath('sale_id', $saleId);
        $item = Sale::query()->findOrFail($saleId)->items()->sole();
        $this->assertSame(1.333, (float) $item->quantity);
        $this->assertSame(1.333, (float) $item->quantity_in_base_unit);
        $this->assertSame(16663.0, (float) $item->subtotal);

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$payload,
            'client_receipt_id' => 'UTAMAPOS012610110002',
            'invoice_number' => 'UTAMAPOS012610110002',
            'items' => [[...$payload['items'][0], 'quantity' => 1.2345]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.quantity']);

        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(8.667, $product->fresh()->stock_on_hand);
        $this->withHeaders($headers)->getJson('/api/cashier/products/lookup?query=BSK-001')
            ->assertOk()
            ->assertJsonPath('product.allows_decimal_quantity', true)
            ->assertJsonPath('product.stock', 8.667);

        app(SaleReturnService::class)->refund($manager, $item->sale, [
            ['sale_item_id' => $item->id, 'quantity' => 0.5, 'disposition' => SaleReturnItem::DISPOSITION_SELLABLE],
        ], 'Salah timbang');

        $this->assertSame(0.833, $item->fresh()->returnable_quantity);
        $this->assertSame(9.167, $product->fresh()->stock_on_hand);
    }

    public function test_online_checkout_accepts_a_decimal_quantity_only_for_a_weighed_unit(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $payload = [
            'client_receipt_id' => 'UTAMAPOS012610110003',
            'invoice_number' => 'UTAMAPOS012610110003',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 1.5]],
            'payments' => [['method' => 'cash', 'amount_received' => 20000]],
        ];

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity' => 'Jumlah Biskuit Kelapa (pcs) harus bilangan bulat.']);
        $this->assertSame(0, Sale::query()->count());

        $unit->update(['allows_decimal_quantity' => true]);
        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)->assertOk()->json('sale_id');

        $this->assertDatabaseHas('sales', ['id' => $saleId, 'total' => 18750]);
        $this->assertSame(1.5, (float) Sale::query()->findOrFail($saleId)->items()->sole()->quantity);
    }

    public function test_whole_quantity_receipts_keep_their_sync_fingerprint(): void
    {
        $this->assertSame(2, SaleItem::normalizeQuantity(2.0));
        $this->assertSame(2, SaleItem::normalizeQuantity('2.000'));
        $this->assertSame(2.5, SaleItem::normalizeQuantity('2.5'));
        $this->assertSame(1.235, SaleItem::normalizeQuantity(1.2345));
        $this->assertSame(25000.0, SaleItem::grossFor(12500, 2));
        $this->assertSame(16663.0, SaleItem::grossFor(12500, 1.333));

        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->json('shift.id');
        $item = [
            'product_id' => $product->id, 'product_unit_id' => $unit->id, 'product_name' => 'Biskuit Kelapa',
            'sku' => 'BSK-001', 'unit' => 'pcs', 'unit_price' => 12500, 'quantity' => 2, 'unit_conversion' => 1,
            'quantity_in_base_unit' => 2, 'gross_subtotal' => 25000, 'discount_mode' => 'amount', 'discount_value' => 0,
            'discount_amount' => 0, 'receipt_discount_amount' => 0, 'total_discount_amount' => 0, 'net_subtotal' => 25000,
        ];
        $payload = [
            'snapshot_version' => 2,
            'client_receipt_id' => 'UTAMAPOS012610110004',
            'invoice_number' => 'UTAMAPOS012610110004',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [$item],
            'gross_subtotal' => 25000,
            'subtotal' => 25000,
            'item_discount' => 0,
            'discount' => ['mode' => 'amount', 'value' => 0, 'amount' => 0],
            'payments' => [['method' => 'cash', 'name' => 'Tunai', 'affects_cash_drawer' => true, 'field_snapshot' => [], 'amount' => 25000, 'amount_received' => 25000, 'change' => 0]],
            'total' => 25000,
            'receipt_text' => 'TOTAL Rp 25.000',
        ];

        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $payload)->assertOk()->json('sale_id');
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$payload,
            'items' => [[...$item, 'quantity' => 2.0, 'quantity_in_base_unit' => 2.0]],
        ])->assertOk()->assertJsonPath('sale_id', $saleId);
        $this->assertSame(1, Sale::query()->count());
    }

    public function test_held_cart_keeps_a_weighed_line_and_counts_it_as_one_item(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk();
        $snapshot = [
            'product_id' => $product->id, 'product_unit_id' => $unit->id, 'name' => 'Biskuit Kelapa', 'sku' => 'BSK-001',
            'unit_name' => 'Pcs', 'unit_abbreviation' => 'pcs', 'barcode' => '8991001001', 'price' => 12500, 'wholesale_price' => 12500,
            'stock' => 10, 'updated_at' => '2026-10-11T00:00:00Z', 'unit_conversion' => 1,
        ];
        $line = ['discount_mode' => 'amount', 'discount_value' => 0, 'discount_reason' => null];

        $held = $this->withHeaders($headers)->postJson('/api/cashier/held-transactions', [
            'client_hold_id' => 'hold-weighed-0001',
            'items' => [
                ['product' => [...$snapshot, 'allows_decimal_quantity' => true], 'quantity' => 1.5, ...$line],
                ['product' => $snapshot, 'quantity' => 3, ...$line],
            ],
            'receipt_discount' => ['mode' => 'amount', 'value' => 0, 'reason' => null],
        ])->assertCreated()
            ->assertJsonPath('held_transaction.item_count', 4)
            ->assertJsonPath('held_transaction.total', 56250);

        $this->withHeaders($headers)->postJson('/api/cashier/held-transactions/'.$held->json('held_transaction.id').'/recall')
            ->assertOk()
            ->assertJsonPath('held_transaction.cart_state.items.0.quantity', 1.5)
            ->assertJsonPath('held_transaction.cart_state.items.0.product.allows_decimal_quantity', true)
            ->assertJsonPath('held_transaction.cart_state.items.1.quantity', 3)
            ->assertJsonMissingPath('held_transaction.cart_state.items.1.product.allows_decimal_quantity');
    }

    public function test_offline_sale_sync_after_a_force_stop_updates_system_cash_without_inventing_a_difference(): void
    {
        $admin = User::factory()->admin()->create();
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $shiftId = $this->withHeaders([
            ...$this->deviceHeaders($machine, $deviceToken),
            'Authorization' => 'Bearer '.$this->login($machine, $deviceToken),
        ])->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk()->json('shift.id');
        $this->actingAs($admin)->post(route('shifts.stop', $shiftId), ['notes' => 'Kasir pulang.'])->assertRedirect();

        $this->withHeaders($this->deviceHeaders($machine, $deviceToken))->postJson('/api/cashier/sales/sync', [
            'snapshot_version' => 1,
            'client_receipt_id' => 'UTAMAPOS012609220077',
            'invoice_number' => 'UTAMAPOS012609220077',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subHour()->toIso8601String(),
            'local_date' => now()->toDateString(),
            'local_time' => now()->format('H:i:s'),
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'product_name' => 'Biskuit Kelapa',
                'sku' => 'BSK-001',
                'barcode' => '8991001001',
                'unit' => 'pcs',
                'unit_price' => 12500,
                'quantity' => 2,
                'unit_conversion' => 1,
                'quantity_in_base_unit' => 2,
                'gross_subtotal' => 25000,
                'discount_mode' => 'amount',
                'discount_value' => 1000,
                'discount_amount' => 1000,
                'discount_reason' => 'Promo offline',
                'receipt_discount_amount' => 2000,
                'total_discount_amount' => 3000,
                'net_subtotal' => 22000,
            ]],
            'subtotal' => 25000,
            'item_discount' => 1000,
            'discount' => ['mode' => 'amount', 'value' => 2000, 'amount' => 2000, 'reason' => 'Voucher offline'],
            'payments' => [[
                'method' => 'cash',
                'name' => 'Tunai',
                'affects_cash_drawer' => true,
                'fields' => [],
                'field_snapshot' => [],
                'amount' => 22000,
                'amount_received' => 25000,
                'change' => 3000,
            ]],
            'total' => 22000,
            'receipt_text' => "Prima Mart\nTOTAL Rp22.000",
        ])->assertOk();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'close_method' => CashierShift::CLOSE_FORCE_STOPPED,
            'expected_closing_balance' => 122000,
            'difference' => 0,
        ]);
    }

    public function test_offline_sale_sync_after_shift_close_preserves_the_device_snapshot(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $authenticatedHeaders = [
            ...$this->deviceHeaders($machine, $deviceToken),
            'Authorization' => 'Bearer '.$this->login($machine, $deviceToken),
        ];
        $shiftId = $this->withHeaders($authenticatedHeaders)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $this->withHeaders($authenticatedHeaders)
            ->postJson("/api/cashier/shifts/{$shiftId}/close", ['counted_cash' => 100000])
            ->assertOk();

        $unit->prices()->update(['is_active' => false]);
        ProductPrice::create([
            'product_unit_id' => $unit->id,
            'amount' => 99999,
            'amount_wholesale' => 99999,
            'is_active' => true,
        ]);

        $payload = [
            'snapshot_version' => 1,
            'client_receipt_id' => 'UTAMAPOS012609220088',
            'invoice_number' => 'UTAMAPOS012609220088',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subHour()->toIso8601String(),
            'local_date' => now()->toDateString(),
            'local_time' => now()->format('H:i:s'),
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'product_name' => 'Biskuit Kelapa lama',
                'sku' => 'BSK-001-LAMA',
                'barcode' => '8991001001',
                'unit' => 'pcs',
                'unit_price' => 12500,
                'quantity' => 2,
                'unit_conversion' => 1,
                'quantity_in_base_unit' => 2,
                'gross_subtotal' => 25000,
                'discount_mode' => 'amount',
                'discount_value' => 1000,
                'discount_amount' => 1000,
                'discount_reason' => 'Promo offline',
                'receipt_discount_amount' => 2000,
                'total_discount_amount' => 3000,
                'net_subtotal' => 22000,
            ]],
            'subtotal' => 25000,
            'item_discount' => 1000,
            'discount' => ['mode' => 'amount', 'value' => 2000, 'amount' => 2000, 'reason' => 'Voucher offline'],
            'payments' => [[
                'method' => 'cash',
                'name' => 'Tunai',
                'affects_cash_drawer' => true,
                'fields' => [],
                'field_snapshot' => [],
                'amount' => 22000,
                'amount_received' => 25000,
                'change' => 3000,
            ]],
            'total' => 22000,
            'receipt_text' => "          Prima Mart\nNo. UTAMAPOS012609220088\nTOTAL Rp22.000",
        ];

        $first = $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk();
        $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/sales/sync', $payload)
            ->assertOk()
            ->assertJsonPath('sale_id', $first->json('sale_id'));

        $saleId = $first->json('sale_id');
        $this->assertDatabaseHas('sale_items', ['sale_id' => $saleId, 'price_type' => 'retail']);
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'cashier_shift_id' => $shiftId,
            'gross_subtotal' => 25000,
            'subtotal' => 24000,
            'discount' => 3000,
            'total' => 22000,
        ]);
        $this->assertDatabaseHas('sale_receipts', [
            'sale_id' => $saleId,
            'invoice_number' => 'UTAMAPOS012609220088',
            'receipt_text' => "          Prima Mart\nNo. UTAMAPOS012609220088\nTOTAL Rp22.000",
        ]);
        $this->assertDatabaseCount('sale_receipts', 1);
        SaleReceipt::create([
            'sale_id' => $saleId,
            'invoice_number' => 'UTAMAPOS012609220088',
            'receipt_text' => 'Cetak ulang',
        ]);
        SaleReceipt::create([
            'sale_id' => null,
            'invoice_number' => 'OFFLINE-RECEIPT-001',
            'receipt_text' => 'Belum terhubung ke penjualan',
        ]);
        $this->assertDatabaseCount('sale_receipts', 3);
        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'expected_closing_balance' => 122000,
            'difference' => -22000,
        ]);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $saleId,
            'product_name' => 'Biskuit Kelapa lama',
            'product_sku' => 'BSK-001-LAMA',
            'unit_price' => 12500,
            'net_subtotal' => 22000,
        ]);

        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(8, $product->refresh()->stock_quantity);

        $invalid = $payload;
        $invalid['client_receipt_id'] = 'UTAMAPOS012609220089';
        $invalid['invoice_number'] = 'UTAMAPOS012609220089';
        $invalid['total'] = 21000;
        $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/sales/sync', $invalid)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('total');
    }

    public function test_returning_a_synced_sale_before_the_stock_job_runs_keeps_stock_and_cost_correct(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $manager = User::factory()->manager()->create();
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS012609220003',
            'invoice_number' => 'UTAMAPOS012609220003',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount_received' => 25000]],
        ])->assertOk()->json('sale_id');
        $sale = Sale::query()->findOrFail($saleId);
        $item = $sale->items()->firstOrFail();

        app(SaleReturnService::class)->refund($manager, $sale, [
            ['sale_item_id' => $item->id, 'quantity' => 1, 'disposition' => SaleReturnItem::DISPOSITION_SELLABLE],
        ], 'Kemasan rusak');

        $this->assertTrue($item->refresh()->stock_processed);
        $this->assertDatabaseHas('sale_return_items', ['sale_item_id' => $item->id, 'unit_cost' => 9000]);
        $this->assertSame(9, $product->refresh()->stock_quantity);

        $this->artisan('sales:process-stock')->assertSuccessful();
        $this->assertSame(9, $product->refresh()->stock_quantity);
    }

    public function test_bootstrap_exposes_the_supervisor_pin_verifier_but_never_the_pin(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $device = $this->deviceHeaders($machine, $deviceToken);

        $response = $this->withHeaders($device)->getJson('/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('pos_machine.supervisor_pin', [
                'algorithm' => 'hmac-sha256',
                'salt' => 'test-salt',
                'hash' => hash_hmac('sha256', '246810', 'test-salt'),
            ]);
        $this->assertStringNotContainsString('246810', $response->getContent());

        $machine->update(['supervisor_pin_hash' => null, 'supervisor_pin_salt' => null]);
        $this->withHeaders($device)->getJson('/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('pos_machine.supervisor_pin', null);
    }

    public function test_sale_sync_keeps_the_store_local_clock_and_bootstrap_exposes_the_location_timezone(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        Location::withoutGlobalScopes()->whereKey($machine->location_id)->update([
            'name' => 'Cabang Jayapura',
            'timezone' => 'Asia/Jayapura',
            'timezone_offset' => 540,
        ]);
        BusinessSetting::withoutGlobalScopes()->updateOrCreate(['business_id' => $machine->business_id], [
            'name' => 'Toko Utama',
            'location_code' => 'UTAMA',
            'receipt_template' => [
                'header' => [['text' => '{nama_lokasi}', 'center' => true], ['text' => 'Telp {telepon}', 'center' => true]],
                'footer' => [['text' => 'Sampai jumpa', 'center' => false]],
            ],
        ]);
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $device = $this->deviceHeaders($machine, $deviceToken);

        $this->withHeaders($device)->getJson('/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('location.timezone', 'Asia/Jayapura')
            ->assertJsonPath('location.timezone_offset', 540)
            ->assertJsonPath('location.receipt_footer', 'Sampai jumpa')
            ->assertJsonPath('receipt.header', [['text' => 'Cabang Jayapura', 'center' => true]])
            ->assertJsonPath('receipt.footer', [['text' => 'Sampai jumpa', 'center' => false]]);

        $headers = [...$device, 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $sale = [
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => '2026-09-19T17:30:00Z',
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 1,
                'discount_mode' => 'amount',
                'discount_value' => 0,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0],
            'payment' => ['method' => 'cash', 'amount_received' => 12500],
        ];

        $explicitId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$sale,
            'client_receipt_id' => 'UTAMAPOS012609200001',
            'invoice_number' => 'UTAMAPOS012609200001',
            'local_date' => '2026-09-20',
            'local_time' => '02:30:00',
        ])->assertOk()->json('sale_id');
        $explicit = Sale::query()->findOrFail($explicitId);
        $this->assertSame('2026-09-20', $explicit->local_date?->toDateString());
        $this->assertSame('02:30:00', $explicit->local_time);

        $derivedId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            ...$sale,
            'client_receipt_id' => 'UTAMAPOS012609200002',
            'invoice_number' => 'UTAMAPOS012609200002',
        ])->assertOk()->json('sale_id');
        $derived = Sale::query()->findOrFail($derivedId);
        $this->assertSame('2026-09-20', $derived->local_date?->toDateString());
        $this->assertSame('02:30:00', $derived->local_time);

        $this->withHeaders($headers)->getJson('/api/cashier/sales')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $explicitId,
                'local_date' => '2026-09-20',
                'local_time' => '02:30:00',
            ]);
    }

    public function test_new_cashier_session_can_sync_receipt_from_deleted_cashier_and_closed_shift(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $oldCashier = User::factory()->create(['username' => 'KasirLama']);
        $oldSession = $this->loginAs($machine, $deviceToken, 'KasirLama');
        $oldHeaders = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$oldSession];
        $shiftId = $this->withHeaders($oldHeaders)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()->json('shift.id');
        $occurredAt = now()->subMinute()->toIso8601String();
        $product = $this->product();
        $unit = $product->units()->firstOrFail();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->delete(route('team.destroy', $oldCashier))->assertRedirect(route('team.index'));
        $this->assertDatabaseHas('cashier_shifts', ['id' => $shiftId, 'status' => CashierShift::STATUS_CLOSED]);

        $newCashier = User::factory()->create(['username' => 'KasirBaru']);
        $newSession = $this->loginAs($machine, $deviceToken, 'KasirBaru');
        $newHeaders = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$newSession];
        $saleId = $this->withHeaders($newHeaders)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS012609230001',
            'invoice_number' => 'UTAMAPOS012609230001',
            'shift_id' => $shiftId,
            'cashier_id' => $oldCashier->id,
            'occurred_at' => $occurredAt,
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 1,
                'discount_mode' => 'amount',
                'discount_value' => 0,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 12500],
        ])->assertOk()->json('sale_id');

        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'user_id' => $oldCashier->id,
            'cashier_shift_id' => $shiftId,
        ]);
        $this->assertNotSame($newCashier->id, Sale::findOrFail($saleId)->user_id);
    }

    public function test_cashier_can_view_machine_sales_and_process_a_supervisor_approved_return(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');

        $saleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS012609220002',
            'invoice_number' => 'UTAMAPOS012609220002',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 2,
                'discount_mode' => 'amount',
                'discount_value' => 0,
                'discount_reason' => null,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0, 'reason' => null],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 30000],
        ])->assertOk()->json('sale_id');

        $history = $this->withHeaders($headers)
            ->getJson('/api/cashier/sales')
            ->assertOk()
            ->assertJsonCount(1, 'sales')
            ->assertJsonPath('sales.0.id', $saleId)
            ->assertJsonPath('sales.0.invoice_number', 'UTAMAPOS012609220002')
            ->assertJsonPath('sales.0.can_refund', true)
            ->assertJsonPath('sales.0.subtotal', 25000)
            ->assertJsonPath('sales.0.item_discount', 0)
            ->assertJsonPath('sales.0.receipt_discount', 0)
            ->assertJsonPath('sales.0.amount_paid', 30000)
            ->assertJsonPath('sales.0.change', 5000)
            ->assertJsonPath('sales.0.items.0.subtotal', 25000)
            ->assertJsonPath('sales.0.items.0.discount', 0)
            ->assertJsonPath('sales.0.items.0.is_default_sale_unit', true)
            ->assertJsonPath('sales.0.items.0.returnable_quantity', 2);
        $saleItemId = $history->json('sales.0.items.0.id');

        $refundKey = (string) Str::uuid();
        $refundPayload = [
            'idempotency_key' => $refundKey,
            'refund_method' => 'bank_transfer',
            'reference_number' => 'TRF-RET-001',
            'notes' => 'Barang salah beli',
            'items' => [
                [
                    'sale_item_id' => $saleItemId,
                    'quantity' => 1,
                    'disposition' => 'sellable',
                    'reason' => 'wrong_item',
                    'notes' => 'Kemasan masih utuh',
                ],
                [
                    'sale_item_id' => $saleItemId,
                    'quantity' => 1,
                    'disposition' => 'damaged',
                    'reason' => 'damaged',
                ],
            ],
        ];
        $this->withHeaders($headers)->postJson("/api/cashier/sales/{$saleId}/refund", $refundPayload)->assertOk()
            ->assertJsonPath('refund.amount', 25000)
            ->assertJsonPath('refund.method', 'bank_transfer')
            ->assertJsonPath('refund.method_label', 'Transfer bank')
            ->assertJsonPath('refund.status', 'completed')
            ->assertJsonPath('refund.reference_number', 'TRF-RET-001')
            ->assertJsonPath('refund.original_invoice_number', 'UTAMAPOS012609220002')
            ->assertJsonPath('refund.invoice_number', 'UTAMAPOS012609220002')
            ->assertJsonPath('refund.cashier', $cashier->name)
            ->assertJsonPath('refund.items.0.product_name', $product->name)
            ->assertJsonPath('refund.items.0.is_default_sale_unit', true)
            ->assertJsonPath('refund.items.0.disposition_label', 'Layak dijual')
            ->assertJsonPath('refund.items.0.reason_label', 'Salah barang')
            ->assertJsonPath('sale.status', Sale::STATUS_REFUNDED)
            ->assertJsonPath('sale.refunded_amount', 25000)
            ->assertJsonPath('sale.items.0.returnable_quantity', 0)
            ->assertJsonCount(1, 'sale.refund_references');

        $this->withHeaders($headers)->postJson("/api/cashier/sales/{$saleId}/refund", $refundPayload)
            ->assertOk()->assertJsonPath('refund.amount', 25000);

        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertDatabaseCount('sale_return_items', 2);
        $this->assertDatabaseCount('sale_return_payments', 1);
        $this->assertDatabaseHas('sale_returns', [
            'idempotency_key' => $refundKey,
            'status' => 'completed',
            'cashier_id' => $cashier->id,
            'cashier_name' => $cashier->name,
            'user_id' => $cashier->id,
            'approved_by' => null,
            'approval_method' => 'supervisor_mode',
            'original_invoice_number' => 'UTAMAPOS012609220002',
        ]);
        $this->assertDatabaseHas('sale_return_items', [
            'sale_item_id' => $saleItemId,
            'quantity' => 1,
            'disposition' => 'sellable',
            'reason' => 'wrong_item',
            'notes' => 'Kemasan masih utuh',
        ]);
        $this->assertDatabaseHas('sale_return_items', [
            'sale_item_id' => $saleItemId,
            'quantity' => 1,
            'disposition' => 'damaged',
            'reason' => 'damaged',
        ]);
        $this->assertDatabaseHas('sale_return_payments', [
            'payment_method' => 'bank_transfer',
            'amount' => 25000,
            'status' => 'completed',
            'reference_number' => 'TRF-RET-001',
        ]);
        $this->assertDatabaseHas('sales', [
            'id' => $saleId,
            'status' => Sale::STATUS_REFUNDED,
            'refunded_amount' => 25000,
        ]);
        $this->assertSame(9, $product->refresh()->stock_quantity);
        $this->withHeaders($headers)->getJson('/api/cashier/shifts/overview')
            ->assertOk()
            ->assertJsonPath('current_shift.cash_refunds', 0)
            ->assertJsonPath('current_shift.expected_cash', 125000);
    }

    public function test_invoice_sequence_returns_the_max_running_number_for_this_machine_and_day(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];

        $this->withHeaders($headers)
            ->getJson('/api/cashier/invoice-sequence?date=2026-09-22')
            ->assertOk()
            ->assertJsonPath('date', '2026-09-22')
            ->assertJsonPath('last_sequence', 0)
            ->assertJsonPath('prefix', 'UTAMAPOS01260922');

        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $product = $this->product();
        $unit = $product->units()->firstOrFail();

        foreach (['UTAMAPOS012609220003', 'UTAMAPOS012609220011'] as $invoice) {
            $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
                'client_receipt_id' => $invoice,
                'invoice_number' => $invoice,
                'shift_id' => $shiftId,
                'cashier_id' => $cashier->id,
                'occurred_at' => '2026-09-22T03:00:00+00:00',
                'items' => [[
                    'product_id' => $product->id,
                    'product_unit_id' => $unit->id,
                    'barcode' => '8991001001',
                    'quantity' => 1,
                    'discount_mode' => 'amount',
                    'discount_value' => 0,
                ]],
                'discount' => ['mode' => 'amount', 'value' => 0],
                'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 12500],
            ])->assertOk();
        }

        $otherMachine = PosMachine::create(['name' => 'Kasir belakang', 'code' => 'POS-02', 'is_active' => true]);
        $otherToken = 'ppd_other-device-token';
        $otherMachine->update([
            'device_token_hash' => hash('sha256', $otherToken),
            'device_token_hint' => substr($otherToken, -8),
            'device_token_rotated_at' => now(),
            'device_token_expires_at' => now()->addDays(90),
            'device_installation_hash' => hash('sha256', 'test-installation-id-0000000000000001'),
            'device_assigned_at' => now(),
        ]);
        $otherCashier = User::factory()->create(['username' => 'Kasir02']);
        $otherSession = (string) $this->withHeaders($this->deviceHeaders($otherMachine, $otherToken))
            ->postJson('/api/cashier/login', [
                'username' => 'Kasir02',
                'password' => 'password',
                'pos_machine_number' => 'POS-02',
            ])->assertOk()->json('token');
        $otherHeaders = [...$this->deviceHeaders($otherMachine, $otherToken), 'Authorization' => 'Bearer '.$otherSession];
        $otherShiftId = $this->withHeaders($otherHeaders)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 50000])
            ->assertOk()
            ->json('shift.id');
        $this->withHeaders($otherHeaders)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS022609220099',
            'invoice_number' => 'UTAMAPOS022609220099',
            'shift_id' => $otherShiftId,
            'cashier_id' => $otherCashier->id,
            'occurred_at' => '2026-09-22T04:00:00+00:00',
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 1,
                'discount_mode' => 'amount',
                'discount_value' => 0,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 12500],
        ])->assertOk();

        $this->withHeaders($headers)
            ->getJson('/api/cashier/invoice-sequence?date=2026-09-22')
            ->assertOk()
            ->assertJsonPath('last_sequence', 11)
            ->assertJsonPath('prefix', 'UTAMAPOS01260922');
    }

    public function test_device_can_sync_payment_methods_with_etag_before_cashier_login(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $admin = User::factory()->admin()->create();

        $this->getJson('/api/payment-methods')->assertUnauthorized();

        $first = $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->getJson('/api/payment-methods')
            ->assertOk()
            ->assertJsonCount(3, 'payment_methods')
            ->assertJsonPath('payment_methods.0.code', 'cash')
            ->assertJsonPath('payment_methods.0.affects_cash_drawer', true)
            ->assertJsonPath('payment_methods.0.fields', [])
            ->assertJsonPath('payment_methods.1.code', 'qris')
            ->assertJsonPath('payment_methods.1.fields.0', ['key' => 'referensi', 'label' => 'Referensi', 'required' => true])
            ->assertJsonStructure(['version', 'generated_at', 'payment_methods' => [['id', 'code', 'name', 'affects_cash_drawer', 'sort_order', 'fields']]]);
        $version = (string) $first->json('version');
        $first->assertHeader('ETag', '"'.$version.'"');

        $this->withHeaders([...$this->deviceHeaders($machine, $deviceToken), 'If-None-Match' => '"'.$version.'"'])
            ->get('/api/payment-methods')
            ->assertStatus(304);

        $this->actingAs($admin)->post(route('payment-methods.store'), [
            'name' => 'EDC BCA',
            'is_active' => true,
            'fields' => [['label' => 'Approval code', 'required' => true]],
        ])->assertRedirect();
        $qris = PaymentMethod::query()->where('code', 'qris')->firstOrFail();
        $this->actingAs($admin)->put(route('payment-methods.update', $qris), [
            'name' => 'QRIS',
            'is_active' => false,
            'fields' => [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]],
        ])->assertRedirect();

        $this->withHeaders([...$this->deviceHeaders($machine, $deviceToken), 'If-None-Match' => '"'.$version.'"'])
            ->getJson('/api/payment-methods')
            ->assertOk()
            ->assertJsonCount(3, 'payment_methods')
            ->assertJsonMissing(['code' => 'qris'])
            ->assertJsonPath('payment_methods.2.name', 'EDC BCA')
            ->assertJsonPath('payment_methods.2.fields.0.key', 'approval_code');
    }

    public function test_sale_sync_captures_payment_fields_and_tolerates_methods_changed_after_the_sale(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $admin = User::factory()->admin()->create();
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $this->withHeaders($headers)->getJson('/api/payment-methods')->assertOk();
        PaymentMethod::query()->update(['updated_at' => now()->subHour()]);
        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $sale = fn (string $receipt, array $payment, string $occurredAt): array => [
            'client_receipt_id' => $receipt,
            'invoice_number' => $receipt,
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => $occurredAt,
            'items' => [[
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'barcode' => '8991001001',
                'quantity' => 1,
                'discount_mode' => 'amount',
                'discount_value' => 0,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0],
            'payment' => [...$payment, 'amount_received' => 12500],
        ];

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $sale(
            'UTAMAPOS012609240001',
            ['method' => 'qris', 'fields' => []],
            now()->subMinute()->toIso8601String(),
        ))->assertUnprocessable()->assertJsonValidationErrors('payment_fields.referensi');

        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $sale(
            'UTAMAPOS012609240002',
            ['method' => 'unknown', 'fields' => []],
            now()->subMinute()->toIso8601String(),
        ))->assertUnprocessable()->assertJsonValidationErrors('payment_method');

        $qrisPayload = $sale(
            'UTAMAPOS012609240003',
            ['method' => 'qris', 'fields' => ['referensi' => 'QR-7788']],
            now()->subMinute()->toIso8601String(),
        );
        $qrisSaleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $qrisPayload)
            ->assertOk()->json('sale_id');
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $qrisSaleId,
            'method_code' => 'qris',
            'method_name' => 'QRIS',
            'reference' => 'QR-7788',
        ]);

        $qris = PaymentMethod::query()->where('code', 'qris')->firstOrFail();
        $this->actingAs($admin)->put(route('payment-methods.update', $qris), [
            'name' => 'QRIS',
            'is_active' => true,
            'fields' => [['key' => 'referensi', 'label' => 'No. RRN', 'required' => true]],
        ])->assertRedirect();
        $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $qrisPayload)
            ->assertOk()
            ->assertJsonPath('sale_id', $qrisSaleId);

        $offlineAt = now()->subMinutes(30)->toIso8601String();
        $transfer = PaymentMethod::query()->where('code', 'transfer')->firstOrFail();
        $this->actingAs($admin)->put(route('payment-methods.update', $transfer), [
            'name' => 'Transfer',
            'is_active' => false,
            'fields' => [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]],
        ])->assertRedirect();
        $transferSaleId = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', $sale(
            'UTAMAPOS012609240004',
            ['method' => 'transfer', 'fields' => []],
            $offlineAt,
        ))->assertOk()->json('sale_id');
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $transferSaleId,
            'method_code' => 'transfer',
            'method_name' => 'Transfer',
            'fields' => null,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/cashier/sales')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $qrisSaleId,
                'payment_reference' => 'QR-7788',
                'payment_fields' => [['key' => 'referensi', 'label' => 'Referensi', 'value' => 'QR-7788']],
            ]);
    }

    public function test_cashier_shift_overview_and_cash_movements_are_complete_and_idempotent(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $sessionToken = $this->login($machine, $deviceToken);
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$sessionToken];

        $this->withHeaders($headers)
            ->getJson('/api/cashier/shifts/overview')
            ->assertOk()
            ->assertJsonPath('current_shift', null)
            ->assertJsonPath('previous_shift', null);

        $shiftId = $this->withHeaders($headers)
            ->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])
            ->assertOk()
            ->json('shift.id');
        $movement = [
            'client_movement_id' => '11edc52b-2918-4d71-9058-f7285e29d894',
            'type' => 'cash_in',
            'amount' => 50000,
            'reason' => 'Tambahan uang kembalian',
            'occurred_at' => now()->subMinute()->toIso8601String(),
        ];

        $this->withHeaders($headers)
            ->postJson("/api/cashier/shifts/{$shiftId}/movements", $movement)
            ->assertOk();
        $this->withHeaders($headers)
            ->postJson("/api/cashier/shifts/{$shiftId}/movements", $movement)
            ->assertOk();
        $this->assertDatabaseCount('cash_movements', 1);

        $this->withHeaders($headers)
            ->getJson('/api/cashier/shifts/overview')
            ->assertOk()
            ->assertJsonPath('current_shift.id', $shiftId)
            ->assertJsonPath('current_shift.cashier_name', $cashier->name)
            ->assertJsonPath('current_shift.pos_machine_name', 'Kasir depan')
            ->assertJsonPath('current_shift.opening_cash', 100000)
            ->assertJsonPath('current_shift.cash_in', 50000)
            ->assertJsonPath('current_shift.expected_cash', 150000)
            ->assertJsonCount(1, 'current_shift.movements');

        $this->withHeaders($headers)
            ->postJson("/api/cashier/shifts/{$shiftId}/close", ['counted_cash' => 150000])
            ->assertOk();
        $this->withHeaders($headers)
            ->getJson('/api/cashier/shifts/overview')
            ->assertOk()
            ->assertJsonPath('current_shift', null)
            ->assertJsonPath('previous_shift.id', $shiftId)
            ->assertJsonPath('previous_shift.status', CashierShift::STATUS_CLOSED)
            ->assertJsonPath('previous_shift.actual_closing_cash', 150000)
            ->assertJsonPath('previous_shift.closing_difference', 0);
    }

    public function test_z_report_is_saved_once_and_history_preserves_the_original_receipt(): void
    {
        [$machine, $token] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $session = $this->login($machine, $token);
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$session];
        $id = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk()->json('shift.id');
        $payload = ['counted_cash' => 100000, 'characters_per_line' => 32];
        $preview = $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/z-report-preview", $payload)->assertOk()->json('report');
        $this->assertNull(CashierShift::findOrFail($id)->z_report);
        $payload['report_revision'] = $preview['revision'];
        $report = $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/close", $payload)->assertOk()->json('report');
        $this->assertNotNull($report['closed_at']);
        $this->assertStringContainsString('Z-REPORT', $report['receipt_text']);
        foreach (explode("\n", $report['receipt_text']) as $line) {
            $this->assertLessThanOrEqual(32, strlen($line));
        }
        $this->assertEquals($report, CashierShift::findOrFail($id)->z_report);
        $machine->update(['name' => 'Nama berubah']);
        $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/close", $payload)->assertOk()->assertJsonPath('report', $report);
        $this->withHeaders($headers)->getJson('/api/cashier/shifts/z-reports')->assertForbidden();
    }

    public function test_z_report_template_fits_both_printer_widths_with_centered_header(): void
    {
        [$machine, $token] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $session = $this->login($machine, $token);
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$session];
        $id = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk()->json('shift.id');
        $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/movements", [
            'client_movement_id' => '5f0c7a8e-3b1d-4c55-9a60-2d1f0b7e4c11',
            'type' => 'cash_out', 'amount' => 15000, 'reason' => 'Beli galon',
            'occurred_at' => now()->toIso8601String(),
        ])->assertOk();

        foreach ([32, 48] as $width) {
            $text = $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/z-report-preview", [
                'counted_cash' => 90000, 'closing_notes' => 'Uang receh kurang', 'characters_per_line' => $width,
            ])->assertOk()->json('report.receipt_text');
            $lines = explode("\n", $text);
            foreach ($lines as $line) {
                $this->assertLessThanOrEqual($width, strlen($line), "Line exceeds $width: '$line'");
            }
            $this->assertSame(str_repeat('=', $width), $lines[0]);
            $this->assertContains(str_pad('*** PRATINJAU Z-REPORT ***', $width, ' ', STR_PAD_BOTH), array_map(fn (string $line): string => str_pad($line, $width), $lines));
            foreach (['[ RINGKASAN PENJUALAN ]', '[ RINCIAN PEMBAYARAN ]', '[ REKONSILIASI KAS ]', '[ AUDIT ]'] as $section) {
                $this->assertContains($section, $lines);
            }
            $this->assertContains('- Kas keluar'.str_pad('-15.000', $width - 12, ' ', STR_PAD_LEFT), $lines);
            $this->assertContains('Kas seharusnya'.str_pad('85.000', $width - 14, ' ', STR_PAD_LEFT), $lines);
            $this->assertContains('Selisih'.str_pad('+5.000', $width - 7, ' ', STR_PAD_LEFT), $lines);
            $this->assertStringContainsString('Catatan: Uang receh kurang', $text);
        }
    }

    public function test_changed_totals_require_review_before_z_report_can_be_finalized(): void
    {
        [$machine, $token] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $session = $this->login($machine, $token);
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$session];
        $id = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000])->assertOk()->json('shift.id');
        $preview = $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/z-report-preview", ['counted_cash' => 100000])->assertOk()->json('report');
        $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/movements", [
            'client_movement_id' => '11edc52b-2918-4d71-9058-f7285e29d895',
            'type' => 'cash_in', 'amount' => 10000, 'reason' => 'Tambahan modal',
            'occurred_at' => now()->toIso8601String(),
        ])->assertOk();
        $this->withHeaders($headers)->postJson("/api/cashier/shifts/$id/close", [
            'counted_cash' => 100000, 'report_revision' => $preview['revision'],
        ])->assertUnprocessable()->assertJsonValidationErrorFor('report_revision');
        $shift = CashierShift::findOrFail($id);
        $this->assertSame(CashierShift::STATUS_OPEN, $shift->status);
        $this->assertNull($shift->z_report);
    }

    public function test_cashier_inventory_workflows_use_the_shared_ledger_and_only_list_own_records(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $second = $this->seedProduct([
            'name' => 'Gula', 'sku' => 'GULA-01', 'barcode' => '8991002001', 'unit' => 'pcs',
            'cost_price' => 5000, 'selling_price' => 7000, 'stock_quantity' => 5,
            'minimum_stock' => 1, 'is_active' => true,
        ]);
        $secondUnit = $second->units()->where('is_base_unit', true)->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$this->login($machine, $token)];

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', [
            'supplier_name' => 'Supplier Prima',
            'notes' => 'Faktur 001',
            'items' => [
                ['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 2, 'unit_cost' => 12000],
                ['product_id' => $second->id, 'product_unit_id' => $secondUnit->id, 'quantity' => 4, 'unit_cost' => 6000],
            ],
        ])->assertCreated()->assertJsonPath('operation.type', 'receiving');
        $this->assertSame(12.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(9500.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('average_cost'));
        $this->assertDatabaseHas('stock_receivings', [
            'supplier_name' => 'Supplier Prima', 'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'created_by' => $cashier->id, 'status' => StockReceiving::STATUS_COMPLETED,
        ]);
        $receiving = StockReceiving::query()->sole();
        $receivingId = $receiving->id;
        $receivedAtDisplay = $receiving->getLocalTime('received_at', format: 'd/m/Y H:i');
        $this->withHeaders($headers)->getJson('/api/cashier/inventory/operations?type=receiving')
            ->assertOk()
            ->assertJsonPath('operations.0.reason_label', 'Pembelian dari supplier')
            ->assertJsonPath('operations.0.supplier_name', 'Supplier Prima')
            ->assertJsonPath('operations.0.item_count', 2)
            ->assertJsonPath('operations.0.total_price', 48000)
            ->assertJsonPath('operations.0.received_at', fn ($value): bool => is_string($value) && $value !== '')
            ->assertJsonPath('operations.0.received_at_display', $receivedAtDisplay)
            ->assertJsonPath('operations.0.received_date_formatted', $receiving->received_date_formatted)
            ->assertJsonPath('operations.0.location_name', $receiving->location->name)
            ->assertJsonPath('operations.0.location_code', $receiving->location->code)
            ->assertJsonPath('operations.0.created_by', $cashier->name)
            ->assertJsonPath('operations.0.created_date_formatted', $receiving->created_date_formatted)
            ->assertJsonPath('operations.0.created_time_formatted', $receiving->created_time_formatted);
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/receivings/$receivingId")
            ->assertOk()
            ->assertJsonPath('draft.status', StockReceiving::STATUS_COMPLETED)
            ->assertJsonPath('draft.status_label', 'Selesai')
            ->assertJsonPath('draft.reason_label', 'Pembelian dari supplier')
            ->assertJsonPath('draft.supplier_name', 'Supplier Prima')
            ->assertJsonPath('draft.received_at_display', $receivedAtDisplay)
            ->assertJsonPath('draft.created_by', $cashier->name)
            ->assertJsonPath('draft.completed_by', $cashier->name)
            ->assertJsonPath('draft.total_cost_label', 'Rp 48.000')
            ->assertJsonPath('draft.lines.0.product_name', $product->name)
            ->assertJsonPath('draft.lines.0.old_stock_label', '10')
            ->assertJsonPath('draft.lines.0.new_stock_label', '12')
            ->assertJsonPath('draft.lines.0.unit_cost_label', 'Rp 12.000')
            ->assertJsonPath('draft.lines.0.subtotal_label', 'Rp 24.000')
            ->assertJsonCount(2, 'draft.items');
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'purchase_receipt', 'user_id' => $cashier->id]);

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'reason' => StockAdjustment::REASON_DAMAGED,
            'notes' => 'Kemasan pecah',
            'items' => [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => -3]],
        ])->assertCreated()->assertJsonPath('operation.reason_label', 'Rusak');
        $this->assertSame(9.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $adjustment = StockAdjustment::query()->where('created_by', $cashier->id)->sole();
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/adjustments/{$adjustment->id}")
            ->assertOk()
            ->assertJsonPath('draft.status_label', 'Selesai')
            ->assertJsonPath('draft.reason_label', 'Rusak')
            ->assertJsonPath('draft.created_by', $cashier->name)
            ->assertJsonPath('draft.completed_at_label', $adjustment->completed_at_label)
            ->assertJsonPath('draft.lines.0.base_quantity', -3)
            ->assertJsonPath('draft.lines.0.quantity_label', '3 '.$unit->name)
            ->assertJsonPath('draft.lines.0.old_stock_label', '12')
            ->assertJsonPath('draft.lines.0.new_stock_label', '9');
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'stock_adjustment', 'user_id' => $cashier->id]);

        $admin = User::factory()->admin()->create([
            'business_id' => $cashier->business_id,
            'location_id' => $cashier->location_id,
        ]);
        $opnames = app(StockOpnameService::class);
        $campaign = $opnames->saveDraft($admin, [
            'name' => 'Opname kasir', 'notes' => null, 'location_ids' => [$cashier->location_id],
            'scope_type' => 'products', 'product_ids' => [$product->id, $second->id], 'category_ids' => [],
            'include_subcategories' => false, 'assignment_mode' => 'automatic',
            'assignment_plan' => [['location_id' => $cashier->location_id, 'cashier_ids' => [$cashier->id], 'assignments' => []]],
            'scheduled_at' => null,
        ]);
        $opnames->publish($admin, $campaign);
        $run = $campaign->fresh()->locations()->firstOrFail();
        $assignment = $run->assignments()->with('items.opnameItem')->firstOrFail();
        $productEntry = $assignment->items->first(fn ($entry): bool => $entry->opnameItem->product_id === $product->id);
        $secondEntry = $assignment->items->first(fn ($entry): bool => $entry->opnameItem->product_id === $second->id);
        $outside = $this->seedProduct([
            'name' => 'Di luar tugas', 'sku' => 'OUT-01', 'barcode' => '8991999', 'unit' => 'pcs',
            'cost_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 1,
            'minimum_stock' => 0, 'is_active' => true,
        ]);
        $outsideUnit = $outside->units()->where('is_base_unit', true)->firstOrFail();

        $this->withHeaders($headers)->getJson('/api/cashier/inventory/stock-opnames')
            ->assertOk()->assertJsonPath('assignments.0.id', $assignment->id)
            ->assertJsonPath('assignments.0.campaign_number', $campaign->number);
        $this->withHeaders($headers)->postJson("/api/cashier/inventory/stock-opnames/{$assignment->id}/scan", ['product_unit_id' => $outsideUnit->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Produk ini tidak termasuk dalam tugas Stock Opname Anda.');
        $this->withHeaders($headers)->postJson("/api/cashier/inventory/stock-opnames/{$assignment->id}/scan", ['product_unit_id' => $unit->id])
            ->assertOk()->assertJsonPath('assignment.items.0.counted_base_qty', 1);
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/stock-opnames/{$assignment->id}/items/{$productEntry->id}", [
            'product_unit_id' => $unit->id, 'quantity' => 8, 'version' => 2,
        ])->assertOk()->assertJsonPath('assignment.items.0.counted_base_qty', 8);
        $this->withHeaders($headers)->postJson("/api/cashier/inventory/stock-opnames/{$assignment->id}/items/{$secondEntry->id}/exclude", [
            'reason' => 'Rak terkunci', 'version' => 1,
        ])->assertOk();
        $this->withHeaders($headers)->postJson("/api/cashier/inventory/stock-opnames/{$assignment->id}/submit")->assertOk();
        $this->assertSame(9.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $opnames->approve($admin, $run->fresh());
        $this->assertSame(8.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertDatabaseHas('inventory_transactions', ['type' => 'stock_opname', 'user_id' => $admin->id]);

        StockAdjustment::query()->create([
            'business_id' => $cashier->business_id, 'location_id' => $cashier->location_id,
            'number' => 'ADJ-OTHER', 'reason' => StockAdjustment::REASON_LOST,
            'created_by' => User::factory()->create()->id, 'completed_at' => now(),
        ]);
        $this->withHeaders($headers)->getJson('/api/cashier/inventory/operations?type=adjustment&search=Kemasan')
            ->assertOk()->assertJsonCount(1, 'operations')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonMissing(['number' => 'ADJ-OTHER']);
        $this->assertSame(3, InventoryTransaction::query()->where('user_id', $cashier->id)->count());
    }

    public function test_cashier_receiving_delivery_survives_draft_edits_and_reaches_valuation(): void
    {
        [$machine, $token] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$this->login($machine, $token)];
        $items = [['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => 10, 'unit_cost' => 9000]];
        $response = $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', ['complete' => false, 'delivery_cost' => 20000, 'items' => $items])->assertCreated();
        $id = $response->json('operation.id');
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/receivings/{$id}")->assertOk()->assertJsonPath('draft.delivery_cost', 20000)->assertJsonPath('draft.delivery_cost_label', 'Rp 20.000')->assertJsonPath('draft.landed_total_label', 'Rp 110.000');
        // An older caller omitting the optional charge must not erase the saved charge.
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/receivings/{$id}", ['complete' => true, 'items' => $items])->assertOk();
        $this->assertDatabaseHas('stock_receiving_items', ['stock_receiving_id' => $id, 'unit_cost' => 9000, 'allocated_delivery_cost' => 20000]);
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/receivings/{$id}")->assertOk()->assertJsonPath('draft.lines.0.allocated_delivery_cost_label', 'Rp 20.000')->assertJsonPath('draft.lines.0.landed_subtotal_label', 'Rp 110.000');
        $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', ['delivery_cost' => -1, 'items' => $items])->assertUnprocessable()->assertJsonValidationErrors('delivery_cost');
        $this->assertEquals(200000, InventoryBalance::query()->where('product_id', $product->id)->value('stock_value'));
    }

    public function test_cashier_receiving_picker_uses_base_stock_and_saves_every_line_field(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $carton = ProductUnit::create([
            'product_id' => $product->id, 'name' => 'Karton', 'abbreviation' => 'ctn',
            'conversion_quantity' => 12, 'is_base_unit' => false, 'is_default_sale_unit' => false,
            'is_default_purchase_unit' => true, 'is_active' => true,
        ]);
        $base = $product->units()->where('is_base_unit', true)->sole();
        foreach ([['8990000001200', true], ['8990000001299', false]] as [$code, $active]) {
            ProductBarcode::create([
                'product_id' => $product->id, 'product_unit_id' => $carton->id, 'barcode' => $code,
                'barcode_type' => 'ean', 'is_primary' => $active, 'is_active' => $active,
            ]);
        }
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$this->login($machine, $token)];

        $this->withHeaders($headers)->getJson('/api/cashier/inventory/products?q=BSK')
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $product->id)
            ->assertJsonPath('products.0.unit', 'pcs')
            ->assertJsonPath('products.0.stock', 10)
            ->assertJsonPath('products.0.cost_price', 9000)
            ->assertJsonCount(2, 'products.0.units')
            ->assertJsonFragment(['id' => $carton->id, 'conversion_quantity' => 12, 'is_default_purchase_unit' => true]);
        $this->withHeaders($headers)->getJson('/api/cashier/inventory/products?q=8990000001200')
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.units.0.id', $base->id)
            ->assertJsonPath('products.0.units.1.id', $carton->id)
            ->assertJsonPath('products.0.units.1.barcodes', ['8990000001200']);
        $this->withHeaders($headers)->getJson('/api/cashier/inventory/products?q=')
            ->assertOk()->assertJsonCount(0, 'products');

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', [
            'supplier_name' => 'Supplier Prima',
            'notes' => 'Faktur 002',
            'items' => [
                ['product_id' => $product->id, 'product_unit_id' => $base->id, 'quantity' => 5, 'unit_cost' => 9000],
                ['product_id' => $product->id, 'product_unit_id' => $carton->id, 'quantity' => 3, 'unit_cost' => 108000],
            ],
        ])->assertCreated();

        $receiving = StockReceiving::query()->with('items')->sole();
        $this->assertSame('Supplier Prima', $receiving->supplier_name);
        $this->assertSame('Faktur 002', $receiving->notes);
        $this->assertSame($cashier->id, $receiving->created_by);
        $this->assertSame($cashier->id, $receiving->completed_by);
        $this->assertSame(StockReceiving::STATUS_COMPLETED, $receiving->status);
        $this->assertNotNull($receiving->received_at);
        $this->assertNotNull($receiving->completed_at);
        $this->assertCount(2, $receiving->items);
        $pieces = $receiving->items->firstWhere('unit_id', $base->id);
        $this->assertSame($product->id, $pieces->product_id);
        $this->assertSame(5.0, (float) $pieces->quantity);
        $this->assertSame(5.0, (float) $pieces->base_quantity);
        $this->assertSame(9000.0, (float) $pieces->unit_cost);
        $this->assertSame(10.0, (float) $pieces->old_stock);
        $this->assertSame(15.0, (float) $pieces->new_stock);
        $cartons = $receiving->items->firstWhere('unit_id', $carton->id);
        $this->assertSame($product->id, $cartons->product_id);
        $this->assertSame(3.0, (float) $cartons->quantity);
        $this->assertSame(36.0, (float) $cartons->base_quantity);
        $this->assertSame(108000.0, (float) $cartons->unit_cost);
        $this->assertSame(15.0, (float) $cartons->old_stock);
        $this->assertSame(51.0, (float) $cartons->new_stock);
        $this->assertSame(51.0, (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity'));
    }

    public function test_cashier_pauses_receiving_and_adjustment_as_drafts_and_completes_them_later(): void
    {
        [$machine, $token] = $this->configuredMachine();
        $cashier = User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$this->login($machine, $token)];
        $stock = fn (): float => (float) InventoryBalance::query()->where('product_id', $product->id)->value('quantity');
        $line = fn (float $quantity, ?float $cost = null): array => array_filter([
            'product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => $quantity, 'unit_cost' => $cost,
        ], fn ($value): bool => $value !== null);

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', [
            'complete' => false, 'reason' => 'gift', 'items' => [$line(2)],
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $receivingId = $this->withHeaders($headers)->postJson('/api/cashier/inventory/receivings', [
            'complete' => false, 'reason' => StockReceiving::REASON_BONUS, 'supplier_name' => 'Supplier Prima', 'items' => [$line(2)],
        ])->assertCreated()->assertJsonPath('operation.status', StockReceiving::STATUS_DRAFT)->json('operation.id');
        $this->assertSame(10.0, $stock());
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/receivings/$receivingId")
            ->assertOk()
            ->assertJsonPath('draft.number', StockReceiving::query()->findOrFail($receivingId)->number)
            ->assertJsonPath('draft.reason', StockReceiving::REASON_BONUS)
            ->assertJsonPath('draft.supplier_name', 'Supplier Prima')
            ->assertJsonPath('draft.items.0.product.id', $product->id)
            ->assertJsonPath('draft.items.0.product.units.0.id', $unit->id)
            ->assertJsonPath('draft.items.0.product_unit_id', $unit->id)
            ->assertJsonPath('draft.items.0.quantity', 2)
            ->assertJsonPath('draft.items.0.unit_cost', null);
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/receivings/$receivingId", ['items' => [$line(3)]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_cost');
        $this->assertSame(10.0, $stock());
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/receivings/$receivingId", [
            'reason' => StockReceiving::REASON_BONUS, 'supplier_name' => 'Supplier Prima', 'items' => [$line(3, 9000)],
        ])->assertOk()->assertJsonPath('operation.status', StockReceiving::STATUS_COMPLETED);
        $this->assertSame(StockReceiving::REASON_BONUS, StockReceiving::query()->findOrFail($receivingId)->reason);
        $this->assertSame(13.0, $stock());
        $this->assertSame(1, StockReceiving::query()->count());
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/receivings/$receivingId", ['items' => [$line(1, 9000)]])
            ->assertUnprocessable();
        $this->withHeaders($headers)->deleteJson("/api/cashier/inventory/receivings/$receivingId")->assertUnprocessable();

        $adjustmentId = $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'complete' => false, 'reason' => StockAdjustment::REASON_DAMAGED, 'notes' => 'Cek gudang', 'items' => [$line(0)],
        ])->assertCreated()
            ->assertJsonPath('operation.status', StockAdjustment::STATUS_DRAFT)
            ->assertJsonPath('operation.status_label', 'Draft')
            ->json('operation.id');
        $this->assertSame(13.0, $stock());
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/adjustments/$adjustmentId")
            ->assertOk()
            ->assertJsonPath('draft.reason', StockAdjustment::REASON_DAMAGED)
            ->assertJsonPath('draft.notes', 'Cek gudang')
            ->assertJsonPath('draft.items.0.quantity', 0);
        $this->withHeaders($headers)->getJson('/api/cashier/inventory/operations?type=adjustment')
            ->assertOk()->assertJsonPath('operations.0.status', StockAdjustment::STATUS_DRAFT);
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/adjustments/$adjustmentId", [
            'reason' => StockAdjustment::REASON_DAMAGED, 'items' => [$line(0)],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->withHeaders($headers)->putJson("/api/cashier/inventory/adjustments/$adjustmentId", [
            'reason' => StockAdjustment::REASON_DAMAGED, 'notes' => 'Cek gudang', 'items' => [$line(-2)],
        ])->assertOk()->assertJsonPath('operation.status', StockAdjustment::STATUS_COMPLETED);
        $this->assertSame(11.0, $stock());
        $completed = StockAdjustment::query()->with('items')->findOrFail($adjustmentId);
        $this->assertNotNull($completed->completed_at);
        $this->assertSame(13.0, $completed->items->sole()->old_stock);
        $this->assertSame(11.0, $completed->items->sole()->new_stock);
        $this->assertDatabaseHas('inventory_transactions', [
            'type' => 'stock_adjustment', 'reference_type' => $completed->getMorphClass(), 'reference_id' => $adjustmentId,
        ]);

        $discardId = $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'complete' => false, 'reason' => StockAdjustment::REASON_LOST, 'items' => [$line(-1)],
        ])->assertCreated()->json('operation.id');
        $this->withHeaders($headers)->deleteJson("/api/cashier/inventory/adjustments/$discardId")->assertOk();
        $this->assertDatabaseMissing('stock_adjustments', ['id' => $discardId]);
        $this->assertDatabaseMissing('stock_adjustment_items', ['stock_adjustment_id' => $discardId]);
        $this->assertSame(11.0, $stock());

        $foreign = StockAdjustment::query()->create([
            'business_id' => $cashier->business_id, 'location_id' => $cashier->location_id, 'number' => 'ADJ-OTHER',
            'reason' => StockAdjustment::REASON_LOST, 'status' => StockAdjustment::STATUS_DRAFT,
            'created_by' => User::factory()->create()->id, 'completed_at' => null,
        ]);
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/adjustments/{$foreign->id}")->assertNotFound();
        $this->withHeaders($headers)->deleteJson("/api/cashier/inventory/adjustments/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseHas('stock_adjustments', ['id' => $foreign->id]);
    }

    public function test_cashier_adjusts_to_counted_stock_on_a_chosen_date(): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 03:00:00', 'UTC'));
        [$machine, $token] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $other = $this->product();
        $unit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $otherUnit = $other->units()->where('is_base_unit', true)->firstOrFail();
        $headers = [...$this->deviceHeaders($machine, $token), 'Authorization' => 'Bearer '.$this->login($machine, $token)];
        $stock = fn (int $productId): float => (float) InventoryBalance::query()->where('product_id', $productId)->value('quantity');
        $lines = [
            ['product_id' => $product->id, 'product_unit_id' => $unit->id, 'new_quantity' => 7],
            ['product_id' => $other->id, 'product_unit_id' => $otherUnit->id, 'new_quantity' => 10],
        ];

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'adjusted_at' => '2026-10-11', 'reason' => StockAdjustment::REASON_CORRECTION, 'items' => $lines,
        ])->assertUnprocessable()->assertJsonValidationErrors(['adjusted_at' => 'Tanggal penyesuaian tidak boleh melewati hari ini.']);

        $draftId = $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'complete' => false, 'adjusted_at' => '2026-10-08', 'reason' => StockAdjustment::REASON_CORRECTION, 'items' => $lines,
        ])->assertCreated()->assertJsonPath('operation.adjusted_date_formatted', '08 Oct 2026')->json('operation.id');
        $this->withHeaders($headers)->getJson("/api/cashier/inventory/adjustments/$draftId")
            ->assertOk()
            ->assertJsonPath('draft.adjusted_at', '2026-10-08')
            ->assertJsonPath('draft.items.0.new_quantity', 7)
            ->assertJsonPath('draft.lines.0.target_quantity_label', '7 '.$unit->name);
        $this->assertSame(10.0, $stock($product->id));

        $this->withHeaders($headers)->putJson("/api/cashier/inventory/adjustments/$draftId", [
            'reason' => StockAdjustment::REASON_CORRECTION, 'items' => $lines,
        ])->assertOk()->assertJsonPath('operation.status', StockAdjustment::STATUS_COMPLETED);

        $this->assertSame(7.0, $stock($product->id));
        $this->assertSame(10.0, $stock($other->id));
        $completed = StockAdjustment::query()->with('items')->findOrFail($draftId);
        $this->assertSame('08 Oct 2026', $completed->adjusted_date_formatted);
        $this->assertSame(-3.0, $completed->items->sole()->base_quantity);
        $this->assertSame(10.0, $completed->items->sole()->old_stock);
        $this->assertSame(7.0, $completed->items->sole()->new_stock);

        $this->withHeaders($headers)->postJson('/api/cashier/inventory/adjustments', [
            'reason' => StockAdjustment::REASON_CORRECTION, 'items' => [$lines[1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(1, StockAdjustment::query()->count());
    }

    /** @return array{PosMachine, string} */
    public function test_barcode_export_lists_every_active_barcode_of_sellable_units(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $base = $product->units()->sole();
        $barcode = fn (ProductUnit $unit, string $code, bool $active = true) => ProductBarcode::create([
            'product_id' => $product->id, 'product_unit_id' => $unit->id, 'barcode' => $code,
            'barcode_type' => 'ean', 'is_primary' => false, 'is_active' => $active,
        ]);
        $barcode($base, '8991001002');
        $barcode($base, '8991001003', false);
        $barcode($base, '8991001004')->delete();
        $unpriced = ProductUnit::create([
            'product_id' => $product->id, 'name' => 'Karton', 'abbreviation' => 'ctn', 'conversion_quantity' => 5,
            'is_base_unit' => false, 'is_default_sale_unit' => false, 'is_default_purchase_unit' => false, 'is_active' => true,
        ]);
        $barcode($unpriced, '8991001005');
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];

        $lines = array_map(
            fn (string $line): array => json_decode($line, true),
            array_values(array_filter(explode("\n", $this->withHeaders($headers)->get('/api/cashier/products/barcodes/export')->assertOk()->streamedContent()))),
        );

        $this->assertSame('metadata', $lines[0]['type']);
        $this->assertSame([
            ['barcode' => '8991001001', 'product_unit_id' => $base->id],
            ['barcode' => '8991001002', 'product_unit_id' => $base->id],
        ], array_slice($lines, 1));
        $this->withHeaders($headers)->get('/api/cashier/products/export')->assertDontSee('"barcodes"', false);
    }

    public function test_name_and_sku_lookups_prefer_the_main_selling_unit(): void
    {
        [$machine, $deviceToken] = $this->configuredMachine();
        User::factory()->create(['username' => 'Kasir01']);
        $product = $this->product();
        $base = $product->units()->sole();
        $pack = app(ProductUnitService::class)->create($product, [
            'name' => 'Pak', 'abbreviation' => 'pak', 'conversion_quantity' => 5, 'price' => 60000, 'price_wholesale' => 60000,
            'is_default_sale_unit' => true,
        ]);
        $coconut = $this->seedProduct([
            'name' => 'Kelapa Muda', 'sku' => 'KLP-001', 'unit' => 'pcs', 'cost_price' => 8000,
            'selling_price' => 10000, 'stock_quantity' => 5, 'minimum_stock' => 1, 'is_active' => true,
        ])->units()->sole();
        $headers = [...$this->deviceHeaders($machine, $deviceToken), 'Authorization' => 'Bearer '.$this->login($machine, $deviceToken)];

        foreach (['BSK-001', 'kelapa'] as $query) {
            $this->withHeaders($headers)
                ->getJson('/api/cashier/products/lookup?query='.$query)
                ->assertOk()
                ->assertJsonPath('product.product_unit_id', $pack->id)
                ->assertJsonPath('product.is_default_sale_unit', true);
        }
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/search?query=kelapa')
            ->assertOk()
            ->assertJsonPath('products.0.product_unit_id', $pack->id)
            ->assertJsonPath('products.1.product_unit_id', $base->id)
            ->assertJsonPath('products.1.is_default_sale_unit', false)
            ->assertJsonPath('products.2.product_unit_id', $coconut->id);
        $this->withHeaders($headers)
            ->getJson('/api/cashier/products/lookup?query=8991001001')
            ->assertOk()
            ->assertJsonPath('product.product_unit_id', $base->id);
    }

    private function configuredMachine(): array
    {
        $machine = $this->machine();
        $token = 'ppd_test-device-token';
        $machine->update([
            'device_token_hash' => hash('sha256', $token),
            'device_token_hint' => substr($token, -8),
            'device_token_rotated_at' => now(),
            'device_token_expires_at' => now()->addDays(90),
            'device_installation_hash' => hash('sha256', 'test-installation-id-0000000000000001'),
            'device_assigned_at' => now(),
            'supervisor_pin_salt' => 'test-salt',
            'supervisor_pin_hash' => hash_hmac('sha256', '246810', 'test-salt'),
        ]);

        return [$machine, $token];
    }

    private function machine(): PosMachine
    {
        $business = Business::query()->first() ?? Business::create([
            'name' => 'Toko Utama',
            'slug' => 'toko-utama',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $location = Location::withoutGlobalScopes()->where('business_id', $business->id)->orderBy('id')->first()
            ?? Location::withoutGlobalScopes()->create([
                'business_id' => $business->id,
                'name' => 'Toko Utama',
                'code' => 'UTAMA',
                'is_active' => true,
            ]);
        if (app(SubscriptionService::class)->current($business) === null) {
            app(SubscriptionService::class)->startTrial($business);
        }

        return PosMachine::create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'name' => 'Kasir depan',
            'code' => 'POS-01',
            'is_active' => true,
        ]);
    }

    /** @return array<string, string> */
    private function deviceHeaders(PosMachine $machine, string $token): array
    {
        return [
            'X-POS-Machine' => $machine->code,
            'X-Device-Token' => $token,
            'X-Device-ID' => 'test-installation-id-0000000000000001',
            'Accept' => 'application/json',
        ];
    }

    private function login(PosMachine $machine, string $deviceToken): string
    {
        return $this->loginAs($machine, $deviceToken, 'Kasir01');
    }

    private function loginAs(PosMachine $machine, string $deviceToken, string $username): string
    {
        return (string) $this->withHeaders($this->deviceHeaders($machine, $deviceToken))
            ->postJson('/api/cashier/login', [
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
}
