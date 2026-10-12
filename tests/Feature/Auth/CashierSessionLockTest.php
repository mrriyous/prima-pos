<?php

namespace Tests\Feature\Auth;

use App\Models\CashierShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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
            'close_method' => CashierShift::CLOSE_FORCE_STOPPED,
            'difference' => 0,
            'closing_notes' => 'Kasir meninggalkan mesin.',
        ]);
        $this->assertDatabaseHas('activity_log', ['subject_type' => CashierShift::class, 'subject_id' => $shift->id, 'event' => 'updated', 'causer_id' => $admin->id]);

        $this->actingAs($admin)->get(route('shifts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('shifts.data.0.difference_formatted', 'Tidak dihitung')
                ->where('shifts.data.0.difference_status', 'uncounted'));
        $this->actingAs($admin)->get(route('shifts.show', $shift))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('shift.closing_counted_balance_formatted', 'Tidak dihitung')
                ->where('shift.difference_formatted', 'Tidak dihitung'));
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
