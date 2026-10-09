<?php

namespace Tests\Feature\Auth;

use App\Models\CashierShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\OperatesCashierShifts;
use Tests\TestCase;

class CashierSessionLockTest extends TestCase
{
    use OperatesCashierShifts;
    use RefreshDatabase;

    public function test_admin_can_stop_an_open_shift_so_the_machine_can_be_used_again(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $shift = $this->openShift($owner);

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
        $this->assertDatabaseHas('activity_log', ['subject_type' => CashierShift::class, 'subject_id' => $shift->id, 'event' => 'updated', 'causer_id' => $admin->id]);

    }

    public function test_manager_can_stop_an_open_shift(): void
    {
        $manager = User::factory()->manager()->create();
        $shift = $this->openShift(User::factory()->create());

        $this->actingAs($manager)->post(route('shifts.stop', $shift), [
            'notes' => 'Mesin tertinggal setelah antrian.',
        ])->assertRedirect();

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
        ]);
    }
}
