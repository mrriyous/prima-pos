<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class ShiftReportTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_saved_z_report_is_only_exposed_to_admins(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $machine = PosMachine::create(['name' => 'POS', 'code' => 'Z-TEST', 'is_active' => true]);
        $shift = CashierShift::create([
            'pos_machine_id' => $machine->id, 'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED, 'opening_balance' => 0,
            'expected_closing_balance' => 0, 'closing_counted_balance' => 0,
            'difference' => 0, 'opened_at' => now(), 'closed_at' => now(),
        ]);
        $shift->forceFill(['z_report' => ['report_number' => 'Z-TEST', 'receipt_text' => 'Saved original']])->save();
        $url = route('shifts.index', ['shift' => $shift->id]);
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('z_report.receipt_text', 'Saved original'));
        $this->actingAs($manager)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('z_report', null));
        $this->actingAs($cashier)->get($url)->assertForbidden();
    }

    public function test_cashier_cannot_view_shift_reports(): void
    {
        $this->actingAs(User::factory()->create())->get(route('shifts.index'))->assertForbidden();
    }

    public function test_admin_dashboard_shows_live_shift_without_operate_permission(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Satu']);
        $product = Product::create([
            'name' => 'Air Mineral',
            'sku' => 'AIR-001',
            'barcode' => '8991001999',
            'unit' => 'pcs',
            'cost_price' => 2000,
            'selling_price' => 5000,
            'stock_quantity' => 20,
            'minimum_stock' => 2,
            'is_active' => true,
        ]);
        $this->checkout($this->openShift($cashier, 150000), $product, 1, 10000);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.permissions', fn ($permissions) => ! $permissions->contains('shifts.operate')
                    && ! $permissions->contains('pos.use'))
                ->has('openShifts', 1)
                ->where('openShifts.0.cashier_name', 'Kasir Satu')
                ->where('openShifts.0.opening_balance_formatted', 'Rp 150.000')
                ->where('openShifts.0.net_sales_formatted', 'Rp 5.000')
                ->has('shiftSales', 1)
                ->where('shiftSales.0.total', 'Rp 5.000'));
    }

    public function test_shift_report_splits_takings_by_payment_method_with_cash_first(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $product = Product::create([
            'name' => 'Air Mineral', 'sku' => 'AIR-002', 'barcode' => '8991001998', 'unit' => 'pcs',
            'cost_price' => 2000, 'selling_price' => 5000, 'stock_quantity' => 20, 'minimum_stock' => 2, 'is_active' => true,
        ]);
        $shift = $this->openShift($cashier, 100000);
        $this->checkout($shift, $product, 2, 10000, Sale::PAYMENT_QRIS, reference: 'QR-001');
        $this->checkout($shift, $product, 1, 5000);

        $this->actingAs($admin)->get(route('shifts.index', ['shift' => $shift->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('shifts.0.net_sales_formatted', 'Rp 15.000')
                ->where('shifts.0.expected_balance_formatted', 'Rp 105.000')
                ->has('shifts.0.payment_totals', 2)
                ->where('shifts.0.payment_totals.0.code', Sale::PAYMENT_CASH)
                ->where('shifts.0.payment_totals.0.total_formatted', 'Rp 5.000')
                ->where('shifts.0.payment_totals.0.affects_cash_drawer', true)
                ->where('shifts.0.payment_totals.1.code', Sale::PAYMENT_QRIS)
                ->where('shifts.0.payment_totals.1.total_formatted', 'Rp 10.000')
                ->has('sales', 2));
    }

    public function test_admin_can_open_shift_report_for_a_previous_date(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Malam']);
        $machine = PosMachine::query()->firstOrCreate(
            ['code' => 'POS-UTAMA'],
            ['name' => 'Mesin POS Utama', 'is_active' => true],
        );
        $openedAt = now()->subDay()->setTime(8, 0);
        CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'opening_balance' => 200000,
            'expected_closing_balance' => 215000,
            'closing_counted_balance' => 214000,
            'difference' => -1000,
            'opened_at' => $openedAt,
            'closed_at' => $openedAt->addHours(8),
        ]);

        $this->actingAs($admin)->get(route('shifts.index', ['date' => $openedAt->toDateString()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts', 1)
                ->where('shifts.0.cashier_name', 'Kasir Malam')
                ->where('shifts.0.expected_balance_formatted', 'Rp 215.000')
                ->where('shifts.0.closing_counted_balance_formatted', 'Rp 214.000'));
    }

    public function test_shift_report_lists_local_times_and_filters_by_jakarta_calendar_day(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir UTC']);
        $machine = PosMachine::query()->firstOrCreate(
            ['code' => 'POS-UTAMA'],
            ['name' => 'Mesin POS Utama', 'is_active' => true],
        );
        CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'opening_balance' => 100000,
            'expected_closing_balance' => 100000,
            'closing_counted_balance' => 100000,
            'difference' => 0,
            'opened_at' => '2026-09-19 17:30:00',
            'closed_at' => '2026-09-19 18:05:00',
        ]);

        $this->actingAs($admin)->get(route('shifts.index', ['date' => '2026-09-20']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts', 1)
                ->where('shifts.0.opened_at_formatted', fn (string $value): bool => str_contains($value, '00:30'))
                ->where('shifts.0.closed_at_formatted', fn (string $value): bool => str_contains($value, '01:05')));

        $this->actingAs($admin)->get(route('shifts.index', ['date' => '2026-09-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts', 0));
    }
}
