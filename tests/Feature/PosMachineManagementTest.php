<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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
            'deleted_at' => null,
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

    public function test_admin_can_reuse_code_from_an_archived_machine(): void
    {
        $admin = User::factory()->admin()->create();
        $archived = PosMachine::create(['name' => 'Mesin lama', 'code' => 'POS-01', 'is_active' => true]);
        $archived->delete();

        $this->actingAs($admin)->post(route('pos-machines.store'), [
            'name' => 'Mesin baru',
            'code' => 'POS-01',
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', [
            'name' => 'Mesin baru',
            'code' => 'POS-01',
            'deleted_at' => null,
        ]);
    }

    public function test_admin_can_rename_a_machine(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => 'Kasir belakang',
            'code' => 'POS-BELAKANG',
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', [
            'id' => $machine->id,
            'name' => 'Kasir belakang',
            'code' => 'POS-BELAKANG',
            'is_active' => true,
        ]);
    }

    public function test_archiving_machine_closes_its_open_shift(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        $shift = CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_OPEN,
            'active_machine_key' => 'pos-machine:'.$machine->id,
            'opening_balance' => 100000,
            'opened_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('pos-machines.destroy', $machine))
            ->assertRedirect(route('pos-machines.index'));

        $this->assertSoftDeleted('pos_machines', ['id' => $machine->id]);
        $this->assertSame(CashierShift::STATUS_CLOSED, $shift->refresh()->status);
        $this->assertSame('Mesin POS dihapus oleh admin.', $shift->closing_notes);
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

    public function test_admin_cannot_create_beyond_active_machine_limit(): void
    {
        config(['pos.max_active_pos_machines' => 2]);
        $admin = User::factory()->admin()->create();
        PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        PosMachine::create(['name' => 'Mesin POS 02', 'code' => 'POS-02', 'is_active' => true]);

        $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
            'name' => 'Mesin POS 03',
            'code' => 'POS-03',
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasErrors('code');

        $this->assertDatabaseMissing('pos_machines', ['code' => 'POS-03', 'deleted_at' => null]);
    }

    public function test_admin_can_create_after_archiving_when_at_limit(): void
    {
        config(['pos.max_active_pos_machines' => 2]);
        $admin = User::factory()->admin()->create();
        PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        $second = PosMachine::create(['name' => 'Mesin POS 02', 'code' => 'POS-02', 'is_active' => true]);

        $this->actingAs($admin)->delete(route('pos-machines.destroy', $second))->assertRedirect(route('pos-machines.index'));

        $this->actingAs($admin)->post(route('pos-machines.store'), [
            'name' => 'Mesin POS 03',
            'code' => 'POS-03',
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', ['code' => 'POS-03', 'is_active' => true, 'deleted_at' => null]);
    }

    public function test_pos_machines_index_supports_search_pagination_and_seat_props(): void
    {
        config(['pos.max_active_pos_machines' => 2]);
        $admin = User::factory()->admin()->create();
        PosMachine::create(['name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true]);
        PosMachine::create(['name' => 'Kasir belakang', 'code' => 'POS-02', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('pos-machines.index', ['search' => 'belakang']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos-machines/Index')
                ->where('active_count', 2)
                ->where('max_active_pos_machines', 2)
                ->where('filters.search', 'belakang')
                ->where('machines.total', 1)
                ->where('machines.data.0.code', 'POS-02')
                ->where('seat_limit_message', 'Paket Anda mencakup 2 mesin POS aktif. Tambah kursi seharga Rp99.000 per bulan untuk menambah mesin.'));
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
