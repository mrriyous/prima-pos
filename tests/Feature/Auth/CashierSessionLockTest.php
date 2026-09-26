<?php

namespace Tests\Feature\Auth;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierSessionLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_stop_an_open_shift_so_the_machine_can_be_used_again(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $machine = $this->machine('POS-01');
        $this->openShift($owner, $machine);
        $shift = CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->firstOrFail();

        $this->actingAs($owner)->post(route('shifts.stop', $shift), [
            'notes' => 'Mencoba menghentikan Shift sendiri.',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('shifts.stop', $shift), [
            'notes' => 'Kasir meninggalkan mesin.',
        ])->assertRedirect();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'difference' => 0,
            'closing_notes' => 'Kasir meninggalkan mesin.',
        ]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Shift dihentikan']);

    }

    public function test_manager_can_stop_an_open_shift(): void
    {
        $manager = User::factory()->manager()->create();
        $cashier = User::factory()->create();
        $machine = $this->machine('POS-01');
        $this->openShift($cashier, $machine);
        $shift = CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->firstOrFail();

        $this->actingAs($manager)->post(route('shifts.stop', $shift), [
            'notes' => 'Mesin tertinggal setelah antrian.',
        ])->assertRedirect();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
        ]);
    }

    private function machine(string $code): PosMachine
    {
        return PosMachine::query()->firstOrCreate(
            ['code' => $code],
            ['name' => 'Mesin '.$code, 'is_active' => true],
        );
    }

    private function openShift(User $user, PosMachine $machine): void
    {
        $this->actingAs($user)
            ->withSession(['pos_machine_id' => $machine->id, 'pos_machine_code' => $machine->code])
            ->postJson(route('store-operations.open'), ['opening_balance' => 100000])
            ->assertOk();
        $this->post(route('logout'));
    }
}
