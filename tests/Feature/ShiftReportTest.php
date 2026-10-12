<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\Location;
use App\Models\PosMachine;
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
        $url = route('shifts.show', $shift);
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('shifts/Show')->where('z_report.receipt_text', 'Saved original'));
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
        $product = $this->seedProduct([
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
        $product = $this->seedProduct([
            'name' => 'Air Mineral', 'sku' => 'AIR-002', 'barcode' => '8991001998', 'unit' => 'pcs',
            'cost_price' => 2000, 'selling_price' => 5000, 'stock_quantity' => 20, 'minimum_stock' => 2, 'is_active' => true,
        ]);
        $shift = $this->openShift($cashier, 100000);
        $this->checkout($shift, $product, 2, 10000, Sale::PAYMENT_QRIS, reference: 'QR-001');
        $this->checkout($shift, $product, 1, 5000);

        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Show')
                ->where('shift.net_sales_formatted', 'Rp 15.000')
                ->where('shift.expected_balance_formatted', 'Rp 105.000')
                ->has('shift.payment_totals', 2)
                ->where('shift.payment_totals.0.code', Sale::PAYMENT_CASH)
                ->where('shift.payment_totals.0.total_formatted', 'Rp 5.000')
                ->where('shift.payment_totals.0.affects_cash_drawer', true)
                ->where('shift.payment_totals.1.code', Sale::PAYMENT_QRIS)
                ->where('shift.payment_totals.1.total_formatted', 'Rp 10.000')
                ->has('sales', 2));
    }

    public function test_shift_detail_lists_its_cash_movements_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $shift = $this->openShift(User::factory()->create(), 100000);
        $otherShift = $this->openShift(User::factory()->create(), 100000, PosMachine::create(['name' => 'POS Lain', 'code' => 'POS-LAIN', 'is_active' => true]));
        $movement = fn (CashierShift $shift, string $type, int $amount, string $reason, string $occurredAt) => CashMovement::create([
            'cashier_shift_id' => $shift->id, 'user_id' => $shift->user_id, 'type' => $type,
            'amount' => $amount, 'reason' => $reason, 'occurred_at' => $occurredAt,
        ]);
        $movement($shift, CashMovement::TYPE_CASH_IN, 50000, 'Tambah modal', '2026-09-19 17:30:00');
        $movement($shift, CashMovement::TYPE_CASH_OUT, 25000, 'Beli galon', '2026-09-19 18:00:00');
        $movement($shift, CashMovement::TYPE_CASH_OUT, 5000, 'Salah catat', '2026-09-19 18:10:00')->delete();
        $movement($otherShift, CashMovement::TYPE_CASH_OUT, 10000, 'Shift lain', '2026-09-19 18:20:00');

        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Show')
                ->has('movements', 2)
                ->where('movements.0.reason', 'Beli galon')
                ->where('movements.0.type', CashMovement::TYPE_CASH_OUT)
                ->where('movements.0.type_label', 'Kas keluar')
                ->where('movements.0.amount_formatted', 'Rp 25.000')
                ->where('movements.1.reason', 'Tambah modal')
                ->where('movements.1.type_label', 'Kas masuk')
                ->where('shift.cash_in_total_formatted', 'Rp 50.000')
                ->where('shift.cash_out_total_formatted', 'Rp 25.000'));
    }

    public function test_shift_list_links_each_shift_to_its_detail_page(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Pagi']);
        $shift = $this->openShift($cashier, 100000);

        $this->actingAs($admin)->get(route('shifts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts.data', 1)
                ->where('shifts.total', 1)
                ->where('shifts.data.0.cashier_name', 'Kasir Pagi')
                ->where('shifts.data.0.report_url', route('shifts.show', $shift))
                ->where('shifts.data.0.closed_date_formatted', null)
                ->where('shifts.data.0.closed_time_formatted', null)
                ->where('shifts.data.0.difference_formatted', null)
                ->where('shifts.data.0.difference_status', null)
                ->missing('shifts.data.0.payment_totals')
                ->missing('sales')
                ->missing('z_report'));

        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('shift.id', $shift->id));

        $this->actingAs($cashier)->get(route('shifts.show', $shift))->assertForbidden();
    }

    public function test_shift_keeps_cashier_machine_and_location_names_after_they_change(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Pagi', 'username' => 'kasirpagi']);
        $machine = PosMachine::create(['name' => 'Kasir Depan', 'code' => 'POS-DPN', 'is_active' => true]);
        $shift = $this->openShift($cashier, 100000, $machine);
        $location = $shift->location;
        $locationName = $location->name;
        $locationCode = $location->code;

        $this->assertSame('kasirpagi', $shift->cashier_username);
        $this->assertSame($locationName, $shift->location_name);
        $this->assertSame($locationCode, $shift->location_code);

        $cashier->update(['name' => 'Nama Baru']);
        $cashier->delete();
        $machine->update(['name' => 'Mesin Baru', 'code' => 'POS-BARU']);
        $machine->delete();
        $location->update(['name' => 'Lokasi Baru']);

        $this->actingAs($admin)->get(route('shifts.index', ['search' => 'kasirpagi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shifts.data', 1)
                ->where('shifts.data.0.cashier_name', 'Kasir Pagi')
                ->where('shifts.data.0.pos_machine_name', 'Kasir Depan')
                ->where('shifts.data.0.pos_machine_code', 'POS-DPN'));

        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('shift.cashier_name', 'Kasir Pagi')
                ->where('shift.pos_machine_name', 'Kasir Depan'));

        $this->assertSame($locationName, $shift->fresh()->location_name);
    }

    public function test_shift_list_shows_signed_cash_difference_for_closed_shifts(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'POS', 'code' => 'POS-SLS', 'is_active' => true]);
        foreach ([['Kurang', -1500], ['Lebih', 2000], ['Pas', 0.2]] as $i => [$name, $difference]) {
            CashierShift::create([
                'pos_machine_id' => $machine->id, 'user_id' => User::factory()->create(['name' => $name])->id,
                'status' => CashierShift::STATUS_CLOSED, 'opening_balance' => 0, 'expected_closing_balance' => 100000,
                'closing_counted_balance' => 100000 + $difference, 'difference' => $difference,
                'opened_at' => now()->subHours(10 - $i), 'closed_at' => now()->subHours(9 - $i),
            ]);
        }

        $rows = collect($this->actingAs($admin)->get(route('shifts.index'))->assertOk()->viewData('page')['props']['shifts']['data'])
            ->keyBy('cashier_name');

        $this->assertSame(['-Rp 1.500', 'short'], [$rows['Kurang']['difference_formatted'], $rows['Kurang']['difference_status']]);
        $this->assertSame(['+Rp 2.000', 'over'], [$rows['Lebih']['difference_formatted'], $rows['Lebih']['difference_status']]);
        $this->assertSame(['Rp 0', 'even'], [$rows['Pas']['difference_formatted'], $rows['Pas']['difference_status']]);
    }

    public function test_shift_list_shows_and_filters_by_location(): void
    {
        $admin = User::factory()->admin()->create();
        $branch = Location::withoutGlobalScopes()->create([
            'business_id' => $admin->business_id,
            'name' => 'Cabang',
            'code' => 'CBG',
            'is_active' => true,
        ]);
        $this->openShift(User::factory()->create(['name' => 'Kasir Utama']), 100000);
        $branchMachine = PosMachine::create(['location_id' => $branch->id, 'name' => 'Kasir Cabang', 'code' => 'POS-CBG', 'is_active' => true]);
        $branchShift = $this->openShift(User::factory()->create(['name' => 'Kasir Cabang']), 100000, $branchMachine);

        $this->actingAs($admin)->get(route('shifts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('shifts.data', 2)
                ->where('filters.location_id', null)
                ->has('locations', 2));

        $this->actingAs($admin)->get(route('shifts.index', ['location_id' => $branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.location_id', $branch->id)
                ->has('shifts.data', 1)
                ->where('shifts.data.0.id', $branchShift->id)
                ->where('shifts.data.0.location_name', 'Cabang')
                ->where('shifts.data.0.location_code', 'CBG'));

        $this->actingAs($admin)->get(route('shifts.index', ['location_id' => 999999]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.location_id', null)
                ->has('shifts.data', 2));
    }

    public function test_shift_list_filters_by_cashier_or_machine_text_and_status(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'Kasir Depan', 'code' => 'POS-DPN', 'is_active' => true]);
        $other = PosMachine::create(['name' => 'Kasir Belakang', 'code' => 'POS-BLK', 'is_active' => true]);
        $base = [
            'status' => CashierShift::STATUS_CLOSED, 'opening_balance' => 0, 'expected_closing_balance' => 0,
            'closing_counted_balance' => 0, 'difference' => 0, 'opened_at' => now()->subHours(3), 'closed_at' => now()->subHour(),
        ];
        CashierShift::create([...$base, 'pos_machine_id' => $machine->id, 'user_id' => User::factory()->create(['name' => 'Siti Aminah'])->id]);
        CashierShift::create([...$base, 'pos_machine_id' => $other->id, 'user_id' => User::factory()->create(['name' => 'Budi', 'username' => 'budi01'])->id]);
        CashierShift::create([...$base, 'status' => CashierShift::STATUS_OPEN, 'closed_at' => null, 'pos_machine_id' => $other->id, 'user_id' => User::factory()->create(['name' => 'Rina'])->id]);

        $names = fn (array $query) => $this->actingAs($admin)->get(route('shifts.index', $query))
            ->assertOk()->viewData('page')['props']['shifts']['data'];

        $this->assertSame(['Siti Aminah'], array_column($names(['search' => 'siti']), 'cashier_name'));
        $this->assertSame(['Budi'], array_column($names(['search' => 'budi01']), 'cashier_name'));
        $this->assertSame(['Siti Aminah'], array_column($names(['search' => 'POS-DPN']), 'cashier_name'));
        $this->assertSame(['Rina'], array_column($names(['status' => CashierShift::STATUS_OPEN]), 'cashier_name'));
        $this->assertCount(2, $names(['status' => CashierShift::STATUS_CLOSED]));
        $this->assertCount(3, $names([]));

        $this->actingAs($admin)->get(route('shifts.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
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

        $day = $openedAt->toDateString();
        $this->actingAs($admin)->get(route('shifts.index', ['from' => $day, 'to' => $day]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts.data', 1)
                ->where('shifts.data.0.cashier_name', 'Kasir Malam')
                ->where('shifts.data.0.expected_balance_formatted', 'Rp 215.000'));

        $today = now()->toDateString();
        $this->actingAs($admin)->get(route('shifts.index', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('shifts.data', 0));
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

        $this->actingAs($admin)->get(route('shifts.index', ['from' => '2026-09-20', 'to' => '2026-09-20']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts.data', 1)
                ->where('shifts.data.0.opened_date_formatted', '20 Sep 2026')
                ->where('shifts.data.0.opened_time_formatted', '00:30')
                ->where('shifts.data.0.closed_date_formatted', '20 Sep 2026')
                ->where('shifts.data.0.closed_time_formatted', '01:05'));

        $this->actingAs($admin)->get(route('shifts.index', ['from' => '2026-09-19', 'to' => '2026-09-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('shifts/Index')
                ->has('shifts.data', 0));

        $this->actingAs($admin)->get(route('shifts.index', ['to' => '2026-09-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('shifts.data', 0));
        $this->actingAs($admin)->get(route('shifts.index', ['from' => '2026-09-21']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('shifts.data', 0));
    }
}
