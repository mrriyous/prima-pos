<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class CashMovementHistoryTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_cashier_cannot_view_cash_movements(): void
    {
        $this->actingAs(User::factory()->create())->get(route('cash-movements.index'))->assertForbidden();
    }

    public function test_list_shows_movements_with_their_shift_and_local_time(): void
    {
        $admin = User::factory()->admin()->create();
        $shift = $this->openShift(User::factory()->create(['name' => 'Kasir Pagi']), 100000);
        $this->movement($shift, CashMovement::TYPE_CASH_OUT, 25000, 'Beli galon', '2026-09-19 17:30:00');

        $this->actingAs($admin)->get(route('cash-movements.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('cash-movements/Index')
                ->has('movements.data', 1)
                ->where('movements.data.0.type_label', 'Kas keluar')
                ->where('movements.data.0.reason', 'Beli galon')
                ->where('movements.data.0.amount_formatted', 'Rp 25.000')
                ->where('movements.data.0.occurred_date_formatted', '20 Sep 2026')
                ->where('movements.data.0.occurred_time_formatted', '00:30')
                ->where('movements.data.0.cashier_name', 'Kasir Pagi')
                ->where('movements.data.0.shift_url', route('shifts.show', [$shift, 'tab' => 'cash'])));
    }

    public function test_list_filters_by_type_text_location_and_local_day(): void
    {
        $admin = User::factory()->admin()->create();
        $branch = Location::withoutGlobalScopes()->create([
            'business_id' => $admin->business_id, 'name' => 'Cabang', 'code' => 'CBG', 'is_active' => true,
        ]);
        $mainShift = $this->openShift(User::factory()->create(['name' => 'Kasir Utama']), 100000);
        $branchMachine = PosMachine::create(['location_id' => $branch->id, 'name' => 'Kasir Cabang', 'code' => 'POS-CBG', 'is_active' => true]);
        $branchShift = $this->openShift(User::factory()->create(['name' => 'Kasir Cabang']), 100000, $branchMachine);
        $this->movement($mainShift, CashMovement::TYPE_CASH_IN, 50000, 'Tambah modal', '2026-09-19 17:30:00');
        $this->movement($mainShift, CashMovement::TYPE_CASH_OUT, 10000, 'Parkir', '2026-09-19 16:00:00');
        $this->movement($branchShift, CashMovement::TYPE_CASH_OUT, 20000, 'Beli plastik', '2026-09-20 03:00:00');

        $reasons = fn (array $query) => array_column(
            $this->actingAs($admin)->get(route('cash-movements.index', $query))->assertOk()->viewData('page')['props']['movements']['data'],
            'reason',
        );

        $this->assertSame(['Beli plastik', 'Tambah modal', 'Parkir'], $reasons([]));
        $this->assertSame(['Tambah modal'], $reasons(['type' => CashMovement::TYPE_CASH_IN]));
        $this->assertSame(['Beli plastik'], $reasons(['search' => 'POS-CBG']));
        $this->assertSame(['Parkir'], $reasons(['search' => 'parkir']));
        $this->assertSame(['Beli plastik'], $reasons(['location_id' => $branch->id]));
        $this->assertSame(['Beli plastik', 'Tambah modal'], $reasons(['from' => '2026-09-20', 'to' => '2026-09-20']));
        $this->assertSame(['Parkir'], $reasons(['to' => '2026-09-19']));

        $this->actingAs($admin)->get(route('cash-movements.index', ['type' => 'bogus']))->assertSessionHasErrors('type');
    }

    public function test_movements_from_another_business_are_never_listed(): void
    {
        $admin = User::factory()->admin()->create();
        $other = Business::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'status' => Business::STATUS_ACTIVE]);
        $otherLocation = Location::withoutGlobalScopes()->create([
            'business_id' => $other->id, 'name' => 'Lain', 'code' => 'LAIN', 'is_active' => true,
        ]);
        $foreignShift = CashierShift::withoutGlobalScopes()->create([
            'business_id' => $other->id, 'location_id' => $otherLocation->id, 'pos_machine_id' => 0,
            'user_id' => $admin->id, 'status' => CashierShift::STATUS_OPEN, 'opening_balance' => 0, 'opened_at' => now(),
        ]);
        $this->movement($foreignShift, CashMovement::TYPE_CASH_OUT, 99000, 'Rahasia toko lain', now()->toDateTimeString());

        $this->actingAs($admin)->get(route('cash-movements.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('movements.data', 0));
    }

    private function movement(CashierShift $shift, string $type, float $amount, string $reason, string $occurredAt): CashMovement
    {
        return CashMovement::create([
            'cashier_shift_id' => $shift->id,
            'user_id' => $shift->user_id,
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
            'occurred_at' => $occurredAt,
        ]);
    }
}
