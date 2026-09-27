<?php

namespace Tests\Feature\Pos;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CheckoutSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_page_exposes_product_catalog(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos/Index')
                ->has('products', 1)
                ->where('products.0.id', $product->id)
                ->where('products.0.price_formatted', 'Rp 12.500')
                ->has('categories', 1)
                ->where(
                    'next_invoice_number',
                    'INV-'.now()->format('ymd').'-0001',
                ));
    }

    public function test_pos_page_previews_the_next_invoice_number_without_reserving_it(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('next_invoice_number', 'INV-'.now()->format('ymd').'-0001'));
        $this->assertDatabaseCount('invoice_sequences', 0);

        $this->actingAs($user)->postJson(route('pos.checkout'), $this->payload($product))->assertOk();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('next_invoice_number', 'INV-'.now()->format('ymd').'-0002'));
        $this->assertDatabaseHas('invoice_sequences', ['current_value' => 1]);
    }

    public function test_pos_catalog_exposes_each_unit_and_its_alternative_barcodes(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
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
        ProductBarcode::create(['product_id' => $product->id, 'product_unit_id' => $carton->id, 'barcode' => '8991001002', 'barcode_type' => 'ean', 'is_primary' => true, 'is_active' => true]);
        ProductBarcode::create(['product_id' => $product->id, 'product_unit_id' => $carton->id, 'barcode' => 'ALT-KARTON-01', 'barcode_type' => 'internal', 'is_primary' => false, 'is_active' => true]);
        ProductPrice::create(['product_unit_id' => $carton->id, 'price_type' => 'retail', 'amount' => 60000, 'is_active' => true]);

        $this->actingAs($user)->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products', 2)
                ->where('products.1.product_unit_id', $carton->id)
                ->where('products.1.unit', 'Karton')
                ->where('products.1.unit_abbreviation', 'ctn')
                ->where('products.1.conversion_quantity', 5)
                ->where('products.1.price_formatted', 'Rp 60.000')
                ->where('products.1.stock_quantity', 2)
                ->where('products.1.barcodes', ['8991001002', 'ALT-KARTON-01']));
    }

    public function test_checkout_requires_an_open_shift(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), $this->payload($product))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('shift');
    }

    public function test_cashier_can_checkout_and_stock_is_reduced(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->postJson(route('pos.checkout'), $this->payload($product))
            ->assertOk()
            ->assertJsonPath('sale.total', 25000)
            ->assertJsonPath('sale.change_amount', 5000)
            ->assertJsonPath('sale.payment_method_label', 'Tunai')
            ->assertJsonPath('sale.cashier', $user->name)
            ->assertJsonPath('sale.pos_machine', 'POS1')
            ->assertJsonPath('sale.items.0.name', 'Biskuit Kelapa')
            ->assertJsonPath('sale.items.0.quantity', 2);

        $sale = Sale::query()->latest('id')->first();
        $this->assertNotNull($sale);
        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
        $this->assertSame(25000.0, (float) $sale->subtotal);
        $this->assertSame(25000.0, (float) $sale->total);
        $this->assertSame(Sale::PAYMENT_CASH, $sale->payment_method);
        $local = now()->utc()->addMinutes(420);
        $this->assertSame($local->toDateString(), $sale->local_date?->toDateString());
        $this->assertSame($local->format('H:i:s'), $sale->local_time);
        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'product_sku' => 'BSK-001',
            'barcode' => '8991001001',
            'quantity' => 2,
            'base_quantity' => 2,
            'unit_price' => 12500,
            'subtotal' => 25000,
            'discount_amount' => 0,
            'net_subtotal' => 25000,
            'unit_cost' => 9000,
            'cost_total' => 18000,
            'gross_profit' => 7000,
        ]);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'base_quantity' => -2,
            'unit_cost' => 9000,
            'balance_quantity_after' => 8,
        ]);
        $this->assertSame(8, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('activity_log', ['description' => 'Penjualan diselesaikan']);
    }

    public function test_checkout_stores_the_barcode_sent_from_the_cashier(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['items'][0]['product_unit_id'] = $product->units()->firstOrFail()->id;
        $payload['items'][0]['barcode'] = '9920202093';

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)->assertOk();

        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'product_sku' => 'BSK-001',
            'barcode' => '9920202093',
            'unit_price' => 12500,
            'subtotal' => 25000,
            'discount_amount' => 0,
            'net_subtotal' => 25000,
        ]);
    }

    public function test_checkout_can_sell_more_than_available_stock(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $payload = $this->payload($product);
        $payload['items'][0]['quantity'] = 11;
        $payload['amount_received'] = 140000;

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertOk()
            ->assertJsonPath('sale.items.0.quantity', 11);

        $this->assertSame(-1, $product->refresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_transaction_lines', [
            'product_id' => $product->id,
            'base_quantity' => -11,
            'balance_quantity_after' => -1,
        ]);
    }

    public function test_cashier_can_apply_item_and_receipt_discounts(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['items'][0]['discount'] = 3000;
        $payload['items'][0]['discount_percentage'] = 12;
        $payload['items'][0]['discount_reason'] = 'Kemasan rusak ringan';
        $payload['discount'] = 2000;
        $payload['discount_percentage'] = 10;
        $payload['discount_reason'] = 'Promo akhir pekan';

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertOk()
            ->assertJsonPath('sale.receipt_discount_percentage', 10)
            ->assertJsonPath('sale.total', 19800)
            ->assertJsonPath('sale.change_amount', 10200);

        $this->assertDatabaseHas('sales', [
            'subtotal' => 25000,
            'discount' => 5200,
            'item_discount_amount' => 3000,
            'receipt_discount_amount' => 2200,
            'receipt_discount_percentage' => 10,
            'discount_reason' => 'Promo akhir pekan',
            'total' => 19800,
        ]);
        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'gross_subtotal' => 25000,
            'discount_percentage' => 12,
            'discount_amount' => 3000,
            'manual_discount_amount' => 3000,
            'discount_reason' => 'Kemasan rusak ringan',
            'receipt_discount_amount' => 2200,
            'total_discount_amount' => 5200,
            'net_subtotal' => 19800,
        ]);
    }

    public function test_discounts_cannot_exceed_their_discountable_amounts(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $payload = $this->payload($product);
        $payload['items'][0]['discount'] = 25001;
        $payload['items'][0]['discount_reason'] = 'Diskon item manual';
        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('items.0.discount');

        $payload = $this->payload($product);
        $payload['items'][0]['discount'] = 5000;
        $payload['items'][0]['discount_reason'] = 'Diskon item manual';
        $payload['discount'] = 20001;
        $payload['discount_reason'] = 'Diskon struk manual';
        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('discount');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_discount_reasons_are_optional(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['items'][0]['discount'] = 1000;
        $payload['items'][0]['discount_reason'] = null;
        $payload['discount'] = 500;
        $payload['discount_reason'] = null;

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertOk();

        $this->assertDatabaseHas('sales', [
            'receipt_discount_amount' => 500,
            'receipt_discount_percentage' => null,
            'discount_reason' => null,
        ]);
        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'discount_percentage' => null,
            'discount_amount' => 1000,
            'manual_discount_amount' => 1000,
            'total_discount_amount' => 1500,
            'discount_reason' => null,
        ]);
    }

    public function test_manager_cannot_operate_the_pos(): void
    {
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct();

        $this->actingAs($manager)->get(route('pos.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('pos.checkout'), $this->payload($product))->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_non_cash_payment_requires_and_stores_a_reference(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['payment_method'] = Sale::PAYMENT_QRIS;
        $payload['amount_received'] = 0;

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('payment_fields.referensi');

        $payload['payment_reference'] = 'QRIS-20260916-001';
        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)->assertOk();

        $this->assertDatabaseHas('sales', [
            'payment_method' => Sale::PAYMENT_QRIS,
            'payment_method_name' => 'QRIS',
            'payment_reference' => 'QRIS-20260916-001',
            'amount_paid' => 25000,
        ]);
    }

    public function test_pos_page_exposes_active_payment_methods(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('payment_methods', 3)
                ->where('payment_methods.0.code', 'cash')
                ->where('payment_methods.0.affects_cash_drawer', true)
                ->where('payment_methods.1.fields.0.required', true));
    }

    public function test_custom_method_enforces_required_fields_and_allows_blank_optional(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        PaymentMethod::create([
            'code' => 'debit_bca',
            'name' => 'Debit BCA',
            'is_system' => false,
            'affects_cash_drawer' => false,
            'is_active' => true,
            'sort_order' => 4,
            'fields' => [
                ['key' => 'approval_code', 'label' => 'Kode approval', 'required' => true],
                ['key' => 'nama_kartu', 'label' => 'Nama pemilik kartu', 'required' => false],
            ],
        ]);
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['payment_method'] = 'debit_bca';
        $payload['amount_received'] = 0;
        $payload['payment_fields'] = ['approval_code' => '', 'nama_kartu' => ''];

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('payment_fields.approval_code');

        $payload['payment_fields'] = ['approval_code' => 'APR-889', 'nama_kartu' => ''];
        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertOk()
            ->assertJsonPath('sale.payment_method_label', 'Debit BCA')
            ->assertJsonPath('sale.payment_fields.0.label', 'Kode approval')
            ->assertJsonPath('sale.payment_fields.0.value', 'APR-889');

        $sale = Sale::query()->firstOrFail();
        $this->assertSame('debit_bca', $sale->payment_method);
        $this->assertSame('APR-889', $sale->payment_reference);
        $this->assertCount(1, $sale->payment_fields);
        $this->assertSame('25000.00', $sale->amount_paid);
    }

    public function test_inactive_payment_method_is_rejected(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        PaymentMethod::query()->where('code', 'qris')->update(['is_active' => false]);
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['payment_method'] = 'qris';
        $payload['payment_reference'] = 'QR-1';

        $this->actingAs($user)->postJson(route('pos.checkout'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('payment_method');
    }

    public function test_non_cash_custom_method_does_not_change_drawer_balance(): void
    {
        $cashier = User::factory()->create();
        $product = $this->createProduct();
        PaymentMethod::create([
            'code' => 'gopay',
            'name' => 'GoPay',
            'is_active' => true,
            'sort_order' => 4,
            'fields' => [],
        ]);
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $payload = $this->payload($product);
        $payload['payment_method'] = 'gopay';
        $payload['amount_received'] = 0;
        $this->actingAs($cashier)->postJson(route('pos.checkout'), $payload)->assertOk();

        $this->actingAs($cashier)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 100000,
        ])->assertOk();

        $this->assertDatabaseHas('cashier_shifts', [
            'expected_closing_balance' => 100000,
            'difference' => 0,
        ]);
    }

    public function test_active_shift_summary_includes_cash_sales(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $product = $this->createProduct();
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $this->actingAs($cashier)->postJson(route('pos.checkout'), $this->payload($product))->assertOk();

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeShift.cashier_name', $cashier->name)
                ->where('activeShift.expected_balance_formatted', 'Rp 125.000'));

        $this->actingAs($cashier)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 125000,
            'closing_notes' => 'Sesuai.',
        ])->assertOk();

        $this->assertDatabaseHas('cashier_shifts', [
            'expected_closing_balance' => 125000,
            'difference' => 0,
        ]);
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

    /** @return array<string, mixed> */
    private function payload(Product $product): array
    {
        return [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'quantity' => 2]],
            'discount' => 0,
            'discount_percentage' => null,
            'discount_reason' => null,
            'payment_method' => Sale::PAYMENT_CASH,
            'payment_reference' => null,
            'amount_received' => 30000,
        ];
    }
}
