<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosMachineManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_manage_pos_machines(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($cashier)->get(route('pos-machines.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('pos-machines.store'), $this->newMachinePayload())->assertForbidden();
    }

    public function test_admin_can_create_an_active_pos_machine(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('pos-machines.store'), [
            'name' => 'Kasir depan',
            'code' => 'pos-02',
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Mesin POS dibuat']);
    }

    public function test_admin_cannot_reuse_an_existing_machine_code(): void
    {
        $admin = User::factory()->admin()->create();
        PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
            'name' => 'Mesin duplikat',
            'code' => 'POS-01',
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasErrors('code');
    }

    public function test_admin_can_rename_and_deactivate_a_machine(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => 'Kasir belakang',
            'code' => 'POS-BELAKANG',
            'is_active' => false,
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', [
            'id' => $machine->id,
            'name' => 'Kasir belakang',
            'code' => 'POS-BELAKANG',
            'is_active' => false,
        ]);
    }

    public function test_machine_with_an_open_shift_cannot_be_deactivated_or_archived(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_OPEN,
            'active_machine_key' => 'pos-machine:'.$machine->id,
            'opening_balance' => 100000,
            'opened_at' => now(),
        ]);

        $this->actingAs($admin)->from(route('pos-machines.index'))->put(route('pos-machines.update', $machine), [
            'name' => $machine->name,
            'code' => $machine->code,
            'is_active' => false,
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasErrors('is_active');
        $this->actingAs($admin)->from(route('pos-machines.index'))->delete(route('pos-machines.destroy', $machine))
            ->assertRedirect(route('pos-machines.index'))->assertSessionHasErrors('is_active');

        $this->assertNotSoftDeleted('pos_machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('pos_machines', ['id' => $machine->id, 'is_active' => true]);
    }

    public function test_admin_can_archive_a_machine_without_deleting_shift_history(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        $shift = CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'opening_balance' => 100000,
            'opened_at' => now()->subHour(),
            'closed_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('pos-machines.destroy', $machine))->assertRedirect(route('pos-machines.index'));

        $this->assertSoftDeleted('pos_machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('cashier_shifts', ['id' => $shift->id, 'pos_machine_id' => $machine->id]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Mesin POS diarsipkan']);
    }

    /** @return array<string, string> */
    private function newMachinePayload(): array
    {
        return [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
        ];
    }
}
