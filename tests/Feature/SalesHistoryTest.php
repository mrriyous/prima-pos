<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_history_can_be_filtered_by_invoice_product_and_payment_method(): void
    {
        [$user, $sale] = $this->sale();

        $this->actingAs($user)->get(route('sales.index', ['search' => 'Biskuit', 'payment_method' => 'cash']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('sales/Index')->has('sales.data', 1)
            ->where('sales.data.0.invoice_number', $sale->invoice_number)
            ->where('sales.data.0.payment_label', 'Tunai'));

        $this->actingAs($user)->get(route('sales.index', ['search' => 'tidak-ada']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));
    }

    public function test_sales_history_can_be_filtered_by_location(): void
    {
        $admin = User::factory()->admin()->create();
        $branch = Location::withoutGlobalScopes()->create([
            'business_id' => $admin->business_id,
            'name' => 'Cabang',
            'code' => 'CBG',
            'is_active' => true,
        ]);
        [, $frontSale] = $this->sale();
        $branchSale = Sale::query()->findOrFail($frontSale->id)->replicate();
        $branchSale->invoice_number = 'INV-260915-0002';
        $branchSale->location_id = $branch->id;
        $branchSale->save();

        $this->actingAs($admin)->get(route('sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 2)
                ->where('filters.location_id', null)
                ->has('locations', 2));

        $this->actingAs($admin)->get(route('sales.index', ['location_id' => $branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.location_id', $branch->id)
                ->has('sales.data', 1)
                ->where('sales.data.0.invoice_number', 'INV-260915-0002')
                ->where('sales.data.0.location', 'Cabang'));
    }

    public function test_sales_history_filters_by_pos_machine_only_within_the_selected_location(): void
    {
        [$admin, $frontSale] = $this->sale();
        $locationId = $frontSale->shift->posMachine->location_id;
        $backMachine = PosMachine::create(['location_id' => $locationId, 'name' => 'Kasir Belakang', 'code' => 'POS-02', 'is_active' => true]);
        $backShift = CashierShift::create(['pos_machine_id' => $backMachine->id, 'user_id' => $admin->id, 'status' => CashierShift::STATUS_OPEN, 'opening_balance' => 0, 'opened_at' => now()]);
        $backSale = $frontSale->replicate();
        $backSale->invoice_number = 'INV-260915-0002';
        $backSale->cashier_shift_id = $backShift->id;
        $backSale->save();

        $this->actingAs($admin)->get(route('sales.index', ['location_id' => $locationId, 'pos_machine_id' => $backMachine->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.pos_machine_id', $backMachine->id)
                ->has('machines', 2)
                ->has('sales.data', 1)
                ->where('sales.data.0.invoice_number', 'INV-260915-0002')
                ->where('sales.data.0.pos_machine_code', 'POS-02')
                ->where('sales.data.0.cashier', $admin->name));

        $this->actingAs($admin)->get(route('sales.index', ['pos_machine_id' => $backMachine->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.pos_machine_id', null)
                ->has('sales.data', 2));

        $backMachine->delete();

        $this->actingAs($admin)->get(route('sales.index', ['search' => 'INV-260915-0002']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.pos_machine_code', 'POS-02'));
    }

    public function test_sale_detail_uses_item_snapshots_for_receipt(): void
    {
        [$user, $sale] = $this->sale();
        $sale->items()->firstOrFail()->product()->update(['name' => 'Nama Baru']);

        $this->actingAs($user)->get("/sales/{$sale->invoice_number}")
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('sales/Show')->where('sale.invoice_number', $sale->invoice_number)
            ->where('sale.items.0.name', 'Biskuit Kelapa')
            ->where('sale.items.0.barcode', '8991001001')
            ->where('sale.items.0.sku', 'BSK-001')
            ->where('sale.items.0.unit_price_formatted', 'Rp 12.500')
            ->where('sale.items.0.subtotal_formatted', 'Rp 25.000')
            ->where('sale.items.0.discount_formatted', 'Rp 0')
            ->where('sale.items.0.total_formatted', 'Rp 25.000')
            ->where('sale.subtotal_formatted', 'Rp 25.000')
            ->where('sale.discount_formatted', 'Rp 0')
            ->where('sale.total_formatted', 'Rp 25.000')
            ->where('sale.stored_receipt', null));
    }

    public function test_sale_detail_shows_the_original_cashier_receipt(): void
    {
        [$user, $sale] = $this->sale();
        $sale->receipts()->create(['invoice_number' => $sale->invoice_number, 'receipt_text' => "Prima Mart\nTOTAL Rp25.000"]);
        $sale->receipts()->create(['invoice_number' => $sale->invoice_number, 'receipt_text' => 'Cetak ulang']);

        $this->actingAs($user)->get(route('sales.show', $sale))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sale.stored_receipt', "Prima Mart\nTOTAL Rp25.000"));
    }

    public function test_sale_detail_shows_where_and_by_whom_it_was_rung_up(): void
    {
        [$user, $sale] = $this->sale();
        $sale->update(['cashier_username' => 'kasir01']);
        $sale->payments()->firstOrFail()->update(['reference' => 'REF-778', 'fields' => [['key' => 'bank', 'label' => 'Bank', 'value' => 'BCA'], ['key' => 'note', 'label' => 'Catatan', 'value' => ' ']]]);
        $sale->shift->posMachine->delete();
        $sale->shift->delete();

        $this->actingAs($user)->get(route('sales.show', $sale))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sale.status_label', 'Selesai')
            ->where('sale.status_badge_class', 'border-emerald-200 bg-emerald-50 text-emerald-700')
            ->where('sale.cashier', $user->name)
            ->where('sale.cashier_username', 'kasir01')
            ->where('sale.pos_machine', 'Mesin POS Utama')
            ->where('sale.pos_machine_code', 'POS-UTAMA')
            ->where('sale.shift.status_label', 'Sedang berjalan')
            ->where('sale.shift.closed_at', null)
            ->where('sale.shift.report_url', route('shifts.show', $sale->cashier_shift_id))
            ->where('sale.items_count_label', '1 produk')
            ->has('sale.payments', 1)
            ->where('sale.payments.0.method', 'Tunai')
            ->where('sale.payments.0.amount_formatted', 'Rp 25.000')
            ->where('sale.payments.0.amount_received_formatted', 'Rp 30.000')
            ->where('sale.payments.0.change_amount_formatted', 'Rp 5.000')
            ->where('sale.payments.0.reference', 'REF-778')
            ->where('sale.payments.0.fields', [['key' => 'bank', 'label' => 'Bank', 'value' => 'BCA']]));
    }

    /** @return array{User, Sale} */
    private function sale(): array
    {
        $user = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS Utama', 'code' => 'POS-UTAMA', 'is_active' => true]);
        $shift = CashierShift::create(['pos_machine_id' => $machine->id, 'user_id' => $user->id, 'status' => CashierShift::STATUS_OPEN, 'opening_balance' => 100000, 'opened_at' => now()]);
        $product = $this->seedProduct(['name' => 'Biskuit Kelapa', 'sku' => 'BSK-001', 'barcode' => '8991001001', 'unit' => 'pcs', 'cost_price' => 9000, 'selling_price' => 12500, 'stock_quantity' => 10, 'minimum_stock' => 2, 'is_active' => true]);
        $unit = $product->units()->firstOrFail();
        $sale = Sale::create(['invoice_number' => 'INV-260915-0001', 'cashier_shift_id' => $shift->id, 'user_id' => $user->id, 'status' => Sale::STATUS_COMPLETED, 'subtotal' => 25000, 'discount' => 0, 'total' => 25000, 'completed_at' => now()]);
        $sale->payments()->create(['method_code' => Sale::PAYMENT_CASH, 'method_name' => 'Tunai', 'affects_cash_drawer' => true, 'amount' => 25000, 'amount_received' => 30000, 'change_amount' => 5000]);
        $sale->items()->create(['product_id' => $product->id, 'product_unit_id' => $unit->id, 'product_name' => 'Biskuit Kelapa', 'product_sku' => 'BSK-001', 'barcode' => '8991001001', 'unit_name' => 'pcs', 'unit_conversion' => 1, 'unit_price' => 12500, 'quantity' => 2, 'quantity_in_base_unit' => 2, 'stock_processed' => true, 'subtotal' => 25000, 'gross_subtotal' => 25000, 'discount_amount' => 0, 'net_subtotal' => 25000, 'unit_cost' => 9000, 'cost_total' => 18000, 'gross_profit' => 7000]);

        return [$user, $sale];
    }
}
