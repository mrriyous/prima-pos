<?php

namespace Tests\Feature\StoreOperations;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreOperationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_can_open_a_shift(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('store-operations.open'), [
            'opening_balance' => 500000,
        ])->assertOk()->assertJsonPath('message', 'Shift berhasil dibuka.');

        $this->assertDatabaseHas('cashier_shifts', [
            'user_id' => $user->id,
            'status' => CashierShift::STATUS_OPEN,
            'opening_balance' => 500000,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => CashierShift::class,
            'event' => 'created',
        ]);
    }

    public function test_only_one_shift_can_be_open_on_the_pos_machine(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 200000])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('opening_balance');

        $this->assertSame(1, CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->count());
    }

    public function test_cash_movements_require_an_open_shift(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_IN,
            'amount' => 50000,
            'reason' => 'Tambahan modal kas',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('shift');
    }

    public function test_cashier_can_record_movements_and_close_with_reconciliation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 500000])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_IN,
            'amount' => 100000,
            'reason' => 'Tambahan modal',
        ])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_OUT,
            'amount' => 25000,
            'reason' => 'Biaya kebersihan',
        ])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 570000,
            'closing_notes' => 'Kurang lima ribu.',
        ])->assertOk()->assertJsonPath('message', 'Shift berhasil ditutup.');

        $this->assertDatabaseHas('cashier_shifts', [
            'status' => CashierShift::STATUS_CLOSED,
            'expected_closing_balance' => 575000,
            'closing_counted_balance' => 570000,
            'difference' => -5000,
        ]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Shift ditutup']);
    }

    public function test_closing_a_shift_with_a_difference_requires_a_reason(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 90000,
        ])->assertUnprocessable()->assertJsonValidationErrorFor('closing_notes');
    }

    public function test_cashier_can_record_cash_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($user)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_OUT,
            'amount' => 25000,
            'reason' => 'Biaya kebersihan',
        ])->assertOk();

        $this->assertDatabaseHas('cash_movements', [
            'user_id' => $user->id,
            'type' => CashMovement::TYPE_CASH_OUT,
            'amount' => 25000,
        ]);
    }

    public function test_cash_out_cannot_exceed_the_system_balance(): void
    {
        $cashier = User::factory()->create();
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();

        $this->actingAs($cashier)->postJson(route('store-operations.movements.store'), [
            'type' => CashMovement::TYPE_CASH_OUT,
            'amount' => 100001,
            'reason' => 'Setoran bank',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('amount');

        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_cashier_sees_drawer_estimate_on_an_open_shift(): void
    {
        $cashier = User::factory()->create();
        $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 300000])->assertOk();

        $this->actingAs($cashier)->get(route('store-operations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('openShift.expected_balance', 300000)
                ->where('openShift.expected_balance_formatted', 'Rp 300.000')
                ->where('openShift.net_sales_formatted', 'Rp 0')
                ->where('openShift.cash_returns_total', 0)
                ->where('context.machine_available', true));
    }

    public function test_store_operation_page_exposes_open_shift_and_history(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('store-operations.open'), ['opening_balance' => 300000])->assertOk();

        $this->actingAs($user)->get(route('store-operations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('store-operations/Index')
                ->where('openShift.opening_balance', 300000)
                ->has('shiftHistory', 0)
                ->where('context.branch_name', 'Toko Utama')
                ->has('context.pos_machine_code'));
    }

    public function test_store_operation_records_use_soft_deletes(): void
    {
        $this->assertContains(SoftDeletes::class, class_uses_recursive(CashierShift::class));
        $this->assertContains(SoftDeletes::class, class_uses_recursive(CashMovement::class));
        $this->assertContains(SoftDeletes::class, class_uses_recursive(User::class));
    }
}
