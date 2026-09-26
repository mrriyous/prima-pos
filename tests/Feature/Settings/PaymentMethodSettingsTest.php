<?php

namespace Tests\Feature\Settings;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentMethodSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_cannot_manage_payment_methods(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('payment-methods.index'))
            ->assertForbidden();
    }

    public function test_admin_sees_seeded_defaults(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('payment-methods.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/PaymentMethods')
                ->has('methods', 3)
                ->where('methods.0.code', 'cash')
                ->where('methods.0.is_immutable', true)
                ->where('methods.1.code', 'qris')
                ->where('methods.2.code', 'transfer'));
    }

    public function test_admin_can_create_custom_method_with_required_and_optional_fields(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('payment-methods.store'), [
            'name' => 'Debit BCA',
            'is_active' => true,
            'fields' => [
                ['label' => 'Kode approval', 'required' => true],
                ['label' => 'Nama pemilik kartu', 'required' => false],
            ],
        ])->assertRedirect(route('payment-methods.index'));

        $method = PaymentMethod::query()->where('name', 'Debit BCA')->firstOrFail();
        $this->assertSame('debit_bca', $method->code);
        $this->assertFalse($method->affects_cash_drawer);
        $this->assertSame([
            ['key' => 'kode_approval', 'label' => 'Kode approval', 'required' => true],
            ['key' => 'nama_pemilik_kartu', 'label' => 'Nama pemilik kartu', 'required' => false],
        ], $method->normalizedFields());
        $this->assertDatabaseHas('activity_log', ['description' => 'Metode pembayaran ditambahkan']);
    }

    public function test_admin_can_update_qris_fields_and_deactivate(): void
    {
        $admin = User::factory()->admin()->create();
        $qris = PaymentMethod::query()->where('code', 'qris')->firstOrFail();

        $this->actingAs($admin)->put(route('payment-methods.update', $qris), [
            'name' => 'QRIS Toko',
            'is_active' => false,
            'fields' => [
                ['key' => 'referensi', 'label' => 'No. referensi', 'required' => false],
            ],
        ])->assertRedirect(route('payment-methods.index'));

        $qris->refresh();
        $this->assertSame('qris', $qris->code);
        $this->assertSame('QRIS Toko', $qris->name);
        $this->assertFalse($qris->is_active);
        $this->assertFalse($qris->normalizedFields()[0]['required']);
    }

    public function test_cash_cannot_be_updated_or_archived(): void
    {
        $admin = User::factory()->admin()->create();
        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();

        $this->actingAs($admin)->put(route('payment-methods.update', $cash), [
            'name' => 'Uang',
            'is_active' => false,
            'fields' => [],
        ])->assertSessionHasErrors('method');

        $this->actingAs($admin)->delete(route('payment-methods.destroy', $cash))
            ->assertSessionHasErrors('method');

        $cash->refresh();
        $this->assertSame('Tunai', $cash->name);
        $this->assertTrue($cash->is_active);
        $this->assertNull($cash->deleted_at);
    }

    public function test_archived_method_keeps_sale_history_label(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $method = PaymentMethod::create([
            'code' => 'ovo',
            'name' => 'OVO',
            'is_active' => true,
            'sort_order' => 4,
            'fields' => [],
        ]);
        $product = Product::create([
            'name' => 'Teh Botol',
            'sku' => 'TEH-001',
            'barcode' => '8991002001',
            'unit' => 'pcs',
            'cost_price' => 3000,
            'selling_price' => 5000,
            'stock_quantity' => 10,
            'minimum_stock' => 1,
            'is_active' => true,
        ]);
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 50000])->assertOk();
        $this->actingAs($cashier)->postJson(route('pos.checkout'), [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'quantity' => 1]],
            'discount' => 0,
            'payment_method' => 'ovo',
            'amount_received' => 0,
        ])->assertOk();

        $this->actingAs($admin)->delete(route('payment-methods.destroy', $method))
            ->assertRedirect(route('payment-methods.index'));

        $this->assertSoftDeleted('payment_methods', ['id' => $method->id]);
        $this->assertSame('OVO', Sale::query()->firstOrFail()->payment_label);
    }

    public function test_shift_report_groups_totals_by_payment_method(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        PaymentMethod::create([
            'code' => 'gopay',
            'name' => 'GoPay',
            'is_active' => true,
            'sort_order' => 4,
            'fields' => [],
        ]);
        $product = Product::create([
            'name' => 'Kopi Sachet',
            'sku' => 'KOP-001',
            'barcode' => '8991003001',
            'unit' => 'pcs',
            'cost_price' => 1000,
            'selling_price' => 2000,
            'stock_quantity' => 50,
            'minimum_stock' => 1,
            'is_active' => true,
        ]);
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 50000])->assertOk();
        foreach ([['cash', 5000, 2], ['gopay', 0, 3]] as [$code, $received, $qty]) {
            $this->actingAs($cashier)->postJson(route('pos.checkout'), [
                'idempotency_key' => (string) Str::uuid(),
                'items' => [['product_id' => $product->id, 'product_unit_id' => $product->units()->value('id'), 'quantity' => $qty]],
                'discount' => 0,
                'payment_method' => $code,
                'amount_received' => $received,
            ])->assertOk();
        }

        $this->actingAs($admin)->get(route('shifts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shifts.0.payment_totals', 2)
                ->where('shifts.0.payment_totals.0.code', 'cash')
                ->where('shifts.0.payment_totals.0.total_formatted', 'Rp 4.000')
                ->where('shifts.0.payment_totals.1.code', 'gopay')
                ->where('shifts.0.payment_totals.1.name', 'GoPay')
                ->where('shifts.0.payment_totals.1.total_formatted', 'Rp 6.000'));
    }
}
