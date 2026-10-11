<?php

namespace Tests\Feature\StoreOperations;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\User;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class StoreOperationTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_cashier_can_open_a_shift(): void
    {
        $user = User::factory()->create();

        $shift = $this->openShift($user, 500000);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'user_id' => $user->id,
            'status' => CashierShift::STATUS_OPEN,
            'opening_balance' => 500000,
            'active_machine_key' => 'pos-machine:'.$this->posMachine()->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => CashierShift::class,
            'event' => 'created',
        ]);
    }

    public function test_open_shift_reserves_the_pos_machine_until_it_is_closed(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->openShift($first);

        $this->assertRejected('opening_balance', fn () => $this->openShift($second));
        $this->assertRejected('opening_balance', fn () => $this->openShift($first, 200000));
        $this->assertSame(1, CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->count());

        $this->operations()->closeShift($first, $this->posMachine(), 100000, null);

        $this->assertSame($second->id, $this->openShift($second)->user_id);
    }

    public function test_cash_movements_require_an_open_shift(): void
    {
        $this->assertRejected('shift', fn () => $this->addMovement(User::factory()->create(), CashMovement::TYPE_CASH_IN, 50000));
    }

    public function test_cashier_cannot_move_cash_on_or_close_another_cashiers_shift(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->openShift($owner);

        $this->assertRejected('shift', fn () => $this->addMovement($other, CashMovement::TYPE_CASH_IN, 10000));
        $this->assertRejected('shift', fn () => $this->operations()->closeShift($other, $this->posMachine(), 100000, null));

        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('cashier_shifts', ['user_id' => $owner->id, 'status' => CashierShift::STATUS_OPEN]);
    }

    public function test_cashier_can_record_movements_and_close_with_reconciliation(): void
    {
        $user = User::factory()->create();
        $this->openShift($user, 500000);
        $this->addMovement($user, CashMovement::TYPE_CASH_IN, 100000);
        $this->addMovement($user, CashMovement::TYPE_CASH_OUT, 25000);

        $this->operations()->closeShift($user, $this->posMachine(), 570000, 'Kurang lima ribu.');

        $this->assertDatabaseHas('cash_movements', ['user_id' => $user->id, 'type' => CashMovement::TYPE_CASH_OUT, 'amount' => 25000]);
        $this->assertDatabaseHas('cashier_shifts', [
            'status' => CashierShift::STATUS_CLOSED,
            'close_method' => CashierShift::CLOSE_COUNTED,
            'active_machine_key' => null,
            'expected_closing_balance' => 575000,
            'closing_counted_balance' => 570000,
            'difference' => -5000,
        ]);
        $this->assertDatabaseHas('activity_log', ['subject_type' => CashierShift::class, 'event' => 'updated']);
    }

    public function test_closing_a_shift_with_a_difference_requires_a_reason(): void
    {
        $user = User::factory()->create();
        $this->openShift($user);

        $this->assertRejected('closing_notes', fn () => $this->operations()->closeShift($user, $this->posMachine(), 90000, null));
    }

    public function test_cash_out_cannot_exceed_the_system_balance(): void
    {
        $cashier = User::factory()->create();
        $this->openShift($cashier);

        $this->assertRejected('amount', fn () => $this->addMovement($cashier, CashMovement::TYPE_CASH_OUT, 100001));

        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_store_operation_records_use_soft_deletes(): void
    {
        $this->assertContains(SoftDeletes::class, class_uses_recursive(CashierShift::class));
        $this->assertContains(SoftDeletes::class, class_uses_recursive(CashMovement::class));
        $this->assertContains(SoftDeletes::class, class_uses_recursive(User::class));
    }

    private function addMovement(User $user, string $type, float $amount): CashMovement
    {
        return $this->operations()->addMovement($user, $this->posMachine(), [
            'type' => $type,
            'amount' => $amount,
            'reason' => 'Tambahan modal kas',
        ]);
    }

    private function operations(): StoreOperationService
    {
        return app(StoreOperationService::class);
    }
}
