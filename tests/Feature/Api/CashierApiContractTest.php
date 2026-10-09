<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pins every cashier API response the Flutter app parses. The first run writes
 * the snapshot; later runs fail on any change in keys, order, types or values.
 * Delete the snapshot file only when the app has been updated for the change.
 */
class CashierApiContractTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = __DIR__.'/snapshots/cashier-api-contract.json';

    private const INSTALLATION_ID = 'test-installation-id-0000000000000001';

    /** @var array<string, mixed> */
    private array $responses = [];

    public function test_cashier_api_responses_match_the_recorded_contract(): void
    {
        $this->travelTo(Carbon::parse('2026-09-22 03:00:00', 'UTC'));
        [$machine, $deviceToken] = $this->configuredMachine();
        $cashier = User::factory()->create(['name' => 'Siti', 'username' => 'Kasir01']);
        User::factory()->manager()->create(['username' => 'Manager01']);
        $product = $this->product();
        $unit = $product->units()->firstOrFail();
        $device = $this->deviceHeaders($machine, $deviceToken);

        $this->record('device.assign', $this->postJson('/api/device/assign', ['token' => $deviceToken, 'installation_id' => self::INSTALLATION_ID]));
        $this->record('health', $this->withHeaders($device)->getJson('/api/health'));
        $this->record('bootstrap', $this->withHeaders($device)->getJson('/api/bootstrap'));
        $this->record('payment_methods', $this->withHeaders($device)->getJson('/api/payment-methods'));
        $login = $this->withHeaders($device)->postJson('/api/cashier/login', [
            'username' => 'kasir01', 'password' => 'password', 'pos_machine_number' => $machine->code,
        ]);
        $this->record('login', $login);
        $headers = [...$device, 'Authorization' => 'Bearer '.$login->json('token')];

        $shift = $this->withHeaders($headers)->postJson('/api/cashier/shifts/open', ['opening_balance' => 100000]);
        $this->record('shifts.open', $shift);
        $shiftId = $shift->json('shift.id');

        $export = $this->withHeaders($headers)->get('/api/cashier/products/export');
        $export->assertOk();
        $this->responses['products.export'] = ['status' => $export->getStatusCode(), 'lines' => array_map(
            fn (string $line): mixed => json_decode($line, true),
            array_values(array_filter(explode("\n", $export->streamedContent()))),
        )];
        $barcodeExport = $this->withHeaders($headers)->get('/api/cashier/products/barcodes/export');
        $barcodeExport->assertOk();
        $this->responses['products.barcodes.export'] = ['status' => $barcodeExport->getStatusCode(), 'lines' => array_map(
            fn (string $line): mixed => json_decode($line, true),
            array_values(array_filter(explode("\n", $barcodeExport->streamedContent()))),
        )];
        $this->record('products.search', $this->withHeaders($headers)->getJson('/api/cashier/products/search?query=biskuit'));
        $this->record('products.lookup.barcode', $this->withHeaders($headers)->getJson('/api/cashier/products/lookup?query=8991001001'));
        $this->record('products.lookup.missing', $this->withHeaders($headers)->getJson('/api/cashier/products/lookup?query=tidak-ada'));

        $sync = $this->withHeaders($headers)->postJson('/api/cashier/sales/sync', [
            'client_receipt_id' => 'UTAMAPOS012609220001',
            'invoice_number' => 'UTAMAPOS012609220001',
            'shift_id' => $shiftId,
            'cashier_id' => $cashier->id,
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'items' => [[
                'product_id' => $product->id, 'product_unit_id' => $unit->id, 'barcode' => '8991001001',
                'quantity' => 2, 'discount_mode' => 'amount', 'discount_value' => 0, 'discount_reason' => null,
            ]],
            'discount' => ['mode' => 'amount', 'value' => 0, 'reason' => null],
            'payment' => ['method' => 'cash', 'reference' => null, 'amount_received' => 30000],
        ]);
        $this->record('sales.sync', $sync);
        $this->record('sales.index', $this->withHeaders($headers)->getJson('/api/cashier/sales'));
        $this->record('sales.index.filtered', $this->withHeaders($headers)->getJson('/api/cashier/sales?invoice_number=0001&date_from=2026-09-22&date_to=2026-09-22'));
        $this->record('sales.index.other_day', $this->withHeaders($headers)->getJson('/api/cashier/sales?date_from=2026-09-23'));
        $this->record('invoice_sequence', $this->withHeaders($headers)->getJson('/api/cashier/invoice-sequence?date=2026-09-22'));

        $this->record('shifts.movements', $this->withHeaders($headers)->postJson("/api/cashier/shifts/{$shiftId}/movements", [
            'client_movement_id' => '6f1c1a52-6a55-4d84-9a0b-6d6a8c1b2f01',
            'type' => 'cash_in', 'amount' => 20000, 'reason' => 'Tambah uang kembalian',
            'occurred_at' => now()->toIso8601String(),
        ]));

        $held = $this->withHeaders($headers)->postJson('/api/cashier/held-transactions', $this->holdPayload($product, $unit->id));
        $this->record('held.store', $held);
        $this->record('held.index', $this->withHeaders($headers)->getJson('/api/cashier/held-transactions'));
        $this->record('held.recall', $this->withHeaders($headers)->postJson('/api/cashier/held-transactions/'.$held->json('held_transaction.id').'/recall'));

        $saleItemId = $this->responses['sales.index']['body']['sales'][0]['items'][0]['id'];
        $this->record('sales.refund', $this->withHeaders($headers)->postJson('/api/cashier/sales/'.$sync->json('sale_id').'/refund', [
            'manager_username' => 'Manager01', 'manager_password' => 'password', 'reason' => 'Barang salah beli',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'disposition' => 'sellable']],
        ]));
        $this->record('sales.refund.bad_manager', $this->withHeaders($headers)->postJson('/api/cashier/sales/'.$sync->json('sale_id').'/refund', [
            'manager_username' => 'Manager01', 'manager_password' => 'wrong', 'reason' => 'Barang salah beli',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'disposition' => 'sellable']],
        ]));

        $this->record('shifts.overview.open', $this->withHeaders($headers)->getJson('/api/cashier/shifts/overview'));
        $preview = $this->withHeaders($headers)->postJson("/api/cashier/shifts/{$shiftId}/z-report-preview", ['counted_cash' => 132500]);
        $this->record('shifts.z_report_preview', $preview);
        $this->record('shifts.close', $this->withHeaders($headers)->postJson("/api/cashier/shifts/{$shiftId}/close", [
            'counted_cash' => 132500, 'report_revision' => $preview->json('report.revision'),
        ]));
        $this->record('shifts.close.again', $this->withHeaders($headers)->postJson("/api/cashier/shifts/{$shiftId}/close", ['counted_cash' => 132500]));
        $this->record('shifts.overview.closed', $this->withHeaders($headers)->getJson('/api/cashier/shifts/overview'));
        $this->record('shifts.z_reports.cashier', $this->withHeaders($headers)->getJson('/api/cashier/shifts/z-reports'));

        $actual = json_encode($this->responses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
        if (! is_file(self::SNAPSHOT)) {
            @mkdir(dirname(self::SNAPSHOT), 0755, true);
            file_put_contents(self::SNAPSHOT, $actual);
            $this->markTestIncomplete('Recorded a new cashier API snapshot; run again to compare.');
        }

        $this->assertSame(file_get_contents(self::SNAPSHOT), $actual);
    }

    private function record(string $name, TestResponse $response): void
    {
        $body = json_decode((string) $response->getContent(), true);
        if (is_array($body)) {
            // Debug-mode exception details are not part of the contract.
            unset($body['exception'], $body['file'], $body['line'], $body['trace']);
        }
        array_walk_recursive($body, function (mixed &$value, string|int $key): void {
            if ($key === 'token') {
                $value = '<token>';
            }
        });
        $this->responses[$name] = ['status' => $response->status(), 'body' => $body];
    }

    /** @return array{PosMachine, string} */
    private function configuredMachine(): array
    {
        $business = Business::query()->first()
            ?? Business::create(['name' => 'Toko Utama', 'slug' => 'toko-utama', 'status' => Business::STATUS_ACTIVE]);
        $location = Location::withoutGlobalScopes()->where('business_id', $business->id)->orderBy('id')->first()
            ?? Location::withoutGlobalScopes()->create(['business_id' => $business->id, 'name' => 'Toko Utama', 'code' => 'UTAMA', 'is_active' => true]);
        if (app(SubscriptionService::class)->current($business) === null) {
            app(SubscriptionService::class)->startTrial($business);
        }
        Subscription::withoutGlobalScopes()->where('business_id', $business->id)->update([
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addYear(),
            'trial_ends_at' => null,
        ]);
        $token = 'ppd_test-device-token';
        $machine = PosMachine::create([
            'business_id' => $business->id, 'location_id' => $location->id, 'name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true,
            'device_token_hash' => hash('sha256', $token), 'device_token_hint' => substr($token, -8),
            'device_token_rotated_at' => now(), 'device_token_expires_at' => now()->addDays(90),
            'supervisor_pin_salt' => 'contract-salt', 'supervisor_pin_hash' => hash_hmac('sha256', '246810', 'contract-salt'),
        ]);

        return [$machine, $token];
    }

    /** @return array<string, string> */
    private function deviceHeaders(PosMachine $machine, string $token): array
    {
        return ['X-POS-Machine' => $machine->code, 'X-Device-Token' => $token, 'X-Device-ID' => self::INSTALLATION_ID, 'Accept' => 'application/json'];
    }

    private function product(): Product
    {
        $category = ProductCategory::create(['name' => 'Makanan', 'slug' => 'makanan', 'is_active' => true]);

        return $this->seedProduct([
            'product_category_id' => $category->id, 'name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'barcode' => '8991001001',
            'unit' => 'pcs', 'cost_price' => 9000, 'selling_price' => 12500, 'wholesale_price' => 12000, 'stock_quantity' => 10, 'minimum_stock' => 2, 'is_active' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function holdPayload(Product $product, int $unitId): array
    {
        return [
            'client_hold_id' => 'hold-client-0001',
            'items' => [[
                'product' => [
                    'product_id' => $product->id, 'product_unit_id' => $unitId, 'name' => $product->name, 'sku' => $product->sku,
                    'unit_name' => 'Pcs', 'unit_abbreviation' => 'pcs', 'barcode' => '8991001001', 'price' => 12500, 'wholesale_price' => 12000, 'stock' => 10,
                    'updated_at' => '2026-09-22T00:00:00Z', 'unit_conversion' => 1,
                ],
                'quantity' => 1, 'discount_mode' => 'amount', 'discount_value' => 0, 'discount_reason' => null,
            ]],
            'receipt_discount' => ['mode' => 'amount', 'value' => 0, 'reason' => null],
        ];
    }
}
