<?php

namespace Tests\Feature\Settings;

use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class PaymentMethodSettingsTest extends TestCase
{
    use OperatesCashierShifts;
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
        $this->assertDatabaseHas('activity_log', ['subject_type' => PaymentMethod::class, 'subject_id' => $method->id, 'event' => 'created', 'causer_id' => $admin->id]);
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

    public function test_cash_cannot_be_updated_or_deleted(): void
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

    public function test_deleted_method_keeps_sale_history_label(): void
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
        $product = $this->seedProduct([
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
        $this->checkout($this->openShift($cashier, 50000), $product, 1, method: 'ovo');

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
        $product = $this->seedProduct([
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
        $shift = $this->openShift($cashier, 50000);
        $this->checkout($shift, $product, 2, 5000);
        $this->checkout($shift, $product, 3, method: 'gopay');

        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shift.payment_totals', 2)
                ->where('shift.payment_totals.0.code', 'cash')
                ->where('shift.payment_totals.0.total_formatted', 'Rp 4.000')
                ->where('shift.payment_totals.1.code', 'gopay')
                ->where('shift.payment_totals.1.name', 'GoPay')
                ->where('shift.payment_totals.1.total_formatted', 'Rp 6.000'));
    }
}
