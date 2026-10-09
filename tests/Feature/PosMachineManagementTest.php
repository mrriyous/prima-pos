<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CashierShift;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            'supervisor_pin' => '135790',
        ])->assertRedirect(route('pos-machines.index'));

        $this->assertDatabaseHas('pos_machines', [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
            'is_active' => true,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('activity_log', ['subject_type' => PosMachine::class, 'event' => 'created', 'causer_id' => $admin->id]);
    }

    public function test_admin_cannot_reuse_an_existing_machine_code(): void
    {
        $admin = User::factory()->admin()->create();
        PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
            'name' => 'Mesin duplikat',
            'code' => 'POS-01',
            'supervisor_pin' => '135790',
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
            'supervisor_pin' => '135790',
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
            'supervisor_pin' => '135790',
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

    public function test_machine_list_shows_who_is_running_the_open_shift(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Pagi']);
        $busy = PosMachine::create(['name' => 'Mesin A', 'code' => 'POS-01', 'is_active' => true]);
        PosMachine::create(['name' => 'Mesin B', 'code' => 'POS-02', 'is_active' => true]);
        CashierShift::create([
            'pos_machine_id' => $busy->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_CLOSED,
            'opening_balance' => 50000,
            'opened_at' => now()->subDay(),
        ]);
        CashierShift::create([
            'pos_machine_id' => $busy->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_OPEN,
            'active_machine_key' => 'pos-machine:'.$busy->id,
            'opening_balance' => 100000,
            'opened_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('pos-machines.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('machines.data.0.has_open_shift', true)
                ->where('machines.data.0.open_shift_operator', 'Kasir Pagi')
                ->where('machines.data.1.has_open_shift', false)
                ->where('machines.data.1.open_shift_operator', null));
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
        $this->assertDatabaseHas('activity_log', ['subject_type' => PosMachine::class, 'subject_id' => $machine->id, 'event' => 'deleted', 'causer_id' => $admin->id]);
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
            'supervisor_pin' => '135790',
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
            'supervisor_pin' => '135790',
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
                ->where('seat_limit_message', 'Paket Anda mencakup 2 Mesin POS aktif. Tambah kapasitas paket untuk mendaftarkan mesin baru.'));
    }

    public function test_pos_machines_index_filters_by_location(): void
    {
        [$front, $branch] = $this->twoLocations();
        $admin = User::factory()->admin()->create();
        PosMachine::create(['location_id' => $front->id, 'name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true]);
        PosMachine::create(['location_id' => $branch->id, 'name' => 'Kasir cabang', 'code' => 'POS-02', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('pos-machines.index', ['location_id' => $branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.location_id', $branch->id)
                ->where('machines.total', 1)
                ->where('machines.data.0.code', 'POS-02')
                ->where('machines.data.0.assigned_users_only', false)
                ->where('machines.data.0.access_summary', 'Semua kasir di lokasi')
                ->where('machines.data.0.device_token_label', 'Belum ada token')
                ->where('machines.data.0.device_connection_label', null)
                ->where('locations.0.option_label', 'Cabang · CBG')
                ->has('cashiers'));
    }

    public function test_admin_can_restrict_a_machine_to_selected_cashiers(): void
    {
        [$front] = $this->twoLocations();
        $admin = User::factory()->admin()->create();
        $siti = User::factory()->create(['location_id' => $front->id]);
        User::factory()->create(['location_id' => $front->id]);

        $this->actingAs($admin)->post(route('pos-machines.store'), [
            ...$this->newMachinePayload(),
            'location_id' => $front->id,
            'assigned_users_only' => true,
            'user_ids' => [$siti->id],
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasNoErrors();

        $machine = PosMachine::query()->where('code', 'POS-02')->firstOrFail();
        $this->assertTrue($machine->assigned_users_only);
        $this->assertSame([$siti->id], $machine->users()->pluck('users.id')->all());

        $this->actingAs($admin)->get(route('pos-machines.index'))
            ->assertInertia(fn (Assert $page) => $page->where('machines.data.0.access_summary', $siti->name));
    }

    public function test_restricted_machine_requires_cashiers_from_its_location(): void
    {
        [$front, $branch] = $this->twoLocations();
        $admin = User::factory()->admin()->create();
        $branchCashier = User::factory()->create(['location_id' => $branch->id]);

        $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
            ...$this->newMachinePayload(),
            'location_id' => $front->id,
            'assigned_users_only' => true,
            'user_ids' => [],
        ])->assertSessionHasErrors(['user_ids' => 'Pilih minimal satu kasir yang boleh memakai mesin ini.']);

        $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
            ...$this->newMachinePayload(),
            'location_id' => $front->id,
            'assigned_users_only' => true,
            'user_ids' => [$branchCashier->id],
        ])->assertSessionHasErrors(['user_ids' => 'Kasir yang dipilih harus bertugas di lokasi mesin ini.']);

        $this->assertDatabaseMissing('pos_machines', ['code' => 'POS-02']);
    }

    public function test_switching_back_to_all_cashiers_clears_assignments(): void
    {
        [$front] = $this->twoLocations();
        $admin = User::factory()->admin()->create();
        $siti = User::factory()->create(['location_id' => $front->id]);
        $machine = PosMachine::create(['location_id' => $front->id, 'name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true, 'assigned_users_only' => true]);
        $machine->users()->sync([$siti->id]);

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => 'Kasir depan',
            'code' => 'POS-01',
            'supervisor_pin' => '135790',
            'location_id' => $front->id,
            'assigned_users_only' => false,
            'user_ids' => [$siti->id],
        ])->assertRedirect(route('pos-machines.index'))->assertSessionHasNoErrors();

        $this->assertFalse($machine->refresh()->assigned_users_only);
        $this->assertSame(0, $machine->users()->count());
    }

    public function test_moving_a_cashier_to_another_location_drops_their_machine_assignments(): void
    {
        [$front, $branch] = $this->twoLocations();
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['location_id' => $front->id, 'username' => 'Kasir01']);
        $machine = PosMachine::create(['location_id' => $front->id, 'name' => 'Kasir depan', 'code' => 'POS-01', 'is_active' => true, 'assigned_users_only' => true]);
        $machine->users()->sync([$cashier->id]);

        $this->actingAs($admin)->put(route('team.update', $cashier), [
            'name' => $cashier->name,
            'username' => 'Kasir01',
            'role' => User::ROLE_CASHIER,
            'location_ids' => [$branch->id],
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $machine->users()->count());
    }

    public function test_new_machine_requires_a_six_digit_supervisor_pin(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['' => 'Masukkan PIN Supervisor 6 angka.', '12345' => 'PIN Supervisor harus 6 angka.', '12a456' => 'PIN Supervisor harus 6 angka.'] as $pin => $message) {
            $this->actingAs($admin)->from(route('pos-machines.index'))->post(route('pos-machines.store'), [
                ...$this->newMachinePayload(),
                'supervisor_pin' => (string) $pin,
            ])->assertSessionHasErrors(['supervisor_pin' => $message]);
        }

        $this->assertDatabaseMissing('pos_machines', ['code' => 'POS-02']);
    }

    public function test_supervisor_pin_is_stored_as_a_salted_hash_and_kept_out_of_the_activity_log(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('pos-machines.store'), $this->newMachinePayload())
            ->assertSessionHasNoErrors();

        $machine = PosMachine::query()->where('code', 'POS-02')->firstOrFail();
        $this->assertSame(32, strlen((string) $machine->supervisor_pin_salt));
        $this->assertSame(hash_hmac('sha256', '135790', (string) $machine->supervisor_pin_salt), $machine->supervisor_pin_hash);
        $this->assertNotNull($machine->supervisor_pin_changed_at);
        $this->assertArrayNotHasKey('supervisor_pin_hash', $machine->toArray());

        $logged = (string) DB::table('activity_log')->where('subject_type', PosMachine::class)->where('subject_id', $machine->id)->value('properties');
        $this->assertStringNotContainsString('supervisor_pin_hash', $logged);
        $this->assertStringNotContainsString('supervisor_pin_salt', $logged);
        $this->assertStringNotContainsString('135790', $logged);
        $this->assertStringContainsString('supervisor_pin_changed_at', $logged);
    }

    public function test_blank_pin_keeps_the_current_one_and_a_new_pin_rotates_the_salt(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('pos-machines.store'), $this->newMachinePayload());
        $machine = PosMachine::query()->where('code', 'POS-02')->firstOrFail();
        $originalSalt = $machine->supervisor_pin_salt;
        $originalHash = $machine->supervisor_pin_hash;

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
            'supervisor_pin' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame($originalHash, $machine->refresh()->supervisor_pin_hash);

        $this->actingAs($admin)->put(route('pos-machines.update', $machine), [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
            'supervisor_pin' => '864201',
        ])->assertSessionHasNoErrors();
        $machine->refresh();
        $this->assertNotSame($originalSalt, $machine->supervisor_pin_salt);
        $this->assertSame(hash_hmac('sha256', '864201', (string) $machine->supervisor_pin_salt), $machine->supervisor_pin_hash);
    }

    public function test_machine_without_a_pin_must_get_one_on_its_next_save(): void
    {
        $admin = User::factory()->admin()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $this->actingAs($admin)->get(route('pos-machines.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('machines.data.0.has_supervisor_pin', false)
                ->where('machines.data.0.supervisor_pin_changed_label', null));

        $this->actingAs($admin)->from(route('pos-machines.index'))->put(route('pos-machines.update', $machine), [
            'name' => 'Mesin POS 01',
            'code' => 'POS-01',
        ])->assertSessionHasErrors(['supervisor_pin' => 'Masukkan PIN Supervisor 6 angka.']);
    }

    /** @return array{Location, Location} */
    private function twoLocations(): array
    {
        $business = Business::query()->orderBy('id')->firstOrFail();

        return [
            Location::withoutGlobalScopes()->create(['business_id' => $business->id, 'name' => 'Toko Depan', 'code' => 'DPN', 'is_active' => true]),
            Location::withoutGlobalScopes()->create(['business_id' => $business->id, 'name' => 'Cabang', 'code' => 'CBG', 'is_active' => true]),
        ];
    }

    /** @return array<string, string> */
    private function newMachinePayload(): array
    {
        return [
            'name' => 'Kasir depan',
            'code' => 'POS-02',
            'supervisor_pin' => '135790',
        ];
    }
}
