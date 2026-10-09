<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_manage_staff(): void
    {
        $cashier = User::factory()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($cashier)->get(route('team.index'))->assertForbidden();
        $this->actingAs($manager)->post(route('team.store'), $this->newStaffPayload())->assertForbidden();
    }

    public function test_admin_can_create_a_verified_staff_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('team.store'), $this->newStaffPayload())
            ->assertRedirect(route('team.index'));

        $staff = User::query()->where('email', 'manager@store.test')->firstOrFail();
        $this->assertSame('ManagerToko', $staff->username);
        $this->assertSame(User::ROLE_MANAGER, $staff->role);
        $this->assertTrue($staff->is_active);
        $this->assertNotNull($staff->email_verified_at);
        $this->assertTrue(Hash::check('password123', $staff->password));
        $this->assertDatabaseHas('activity_log', ['subject_type' => User::class, 'subject_id' => $staff->id, 'event' => 'created', 'causer_id' => $admin->id]);
    }

    public function test_new_admin_without_a_location_covers_every_outlet(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('team.store'), [
            ...$this->newStaffPayload(),
            'name' => 'Admin Kedua',
            'username' => 'AdminKedua',
            'email' => 'admin-kedua@store.test',
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('team.index'));

        $created = User::query()->where('email', 'admin-kedua@store.test')->firstOrFail();
        $this->assertTrue($created->assigned_to_all_locations);
        $this->assertSame($admin->location_id, $created->location_id);
    }

    public function test_admin_can_create_staff_without_an_email(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = $this->newStaffPayload();
        unset($payload['email']);
        $payload['role'] = User::ROLE_CASHIER;

        $this->actingAs($admin)->post(route('team.store'), $payload)
            ->assertRedirect(route('team.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'username' => 'ManagerToko',
            'email' => null,
            'role' => User::ROLE_CASHIER,
        ]);
    }

    public function test_admin_can_change_role_and_deactivate_staff(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->put(route('team.update', $staff), [
            'name' => 'Supervisor Toko',
            'username' => 'supervisor',
            'email' => 'supervisor@store.test',
            'role' => User::ROLE_MANAGER,
            'location_ids' => [$this->defaultLocationId()],
            'is_active' => false,
        ])->assertRedirect(route('team.index'));

        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'name' => 'Supervisor Toko',
            'username' => 'supervisor',
            'email' => 'supervisor@store.test',
            'role' => User::ROLE_MANAGER,
            'is_active' => false,
        ]);
    }

    public function test_staff_username_rejects_spaces_and_symbols_with_a_clear_message(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = $this->newStaffPayload();
        $payload['username'] = 'Kasir 01!';

        $this->actingAs($admin)->post(route('team.store'), $payload)
            ->assertSessionHasErrors([
                'username' => 'Username hanya boleh berisi huruf dan angka, tanpa spasi atau simbol.',
            ]);
    }

    public function test_short_staff_password_has_a_clear_message(): void
    {
        $admin = User::factory()->admin()->create();
        $payload = $this->newStaffPayload();
        $payload['password'] = 'short';
        $payload['password_confirmation'] = 'short';

        $this->actingAs($admin)->post(route('team.store'), $payload)
            ->assertSessionHasErrors([
                'password' => 'Kata sandi harus terdiri dari minimal 8 karakter.',
            ]);
    }

    public function test_admin_cannot_demote_or_deactivate_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->from(route('team.index'))->put(route('team.update', $admin), [
            'name' => $admin->name,
            'username' => $admin->username,
            'email' => $admin->email,
            'role' => User::ROLE_MANAGER,
            'location_ids' => [$this->defaultLocationId()],
            'is_active' => false,
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_ADMIN, $admin->refresh()->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_deactivating_cashier_closes_open_shift_and_revokes_access(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $shiftId = $this->openShiftFor($cashier)->id;

        $payload = ['name' => $cashier->name, 'username' => $cashier->username, 'email' => $cashier->email, 'role' => $cashier->role, 'location_ids' => [$cashier->location_id], 'is_active' => false];
        $this->actingAs($admin)->put(route('team.update', $cashier), $payload)
            ->assertRedirect(route('team.index'));

        $this->assertNotSoftDeleted('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'status' => CashierShift::STATUS_CLOSED,
            'closing_notes' => 'Akses kasir diubah oleh admin.',
        ]);
    }

    public function test_moving_a_cashier_to_another_location_closes_their_open_shift(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $second = $this->secondLocation();
        $shift = $this->openShiftFor($cashier);

        $this->actingAs($admin)->put(route('team.update', $cashier), [
            ...$this->updatePayload($cashier),
            'location_ids' => [$second->id],
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $this->assertSame($second->id, $cashier->refresh()->location_id);
        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'closing_notes' => 'Akses kasir diubah oleh admin.',
        ]);
    }

    public function test_admin_can_archive_staff_without_deleting_operational_history(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();

        $this->actingAs($admin)->delete(route('team.destroy', $cashier))->assertRedirect(route('team.index'));

        $this->assertSoftDeleted('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('activity_log', ['subject_type' => User::class, 'subject_id' => $cashier->id, 'event' => 'deleted', 'causer_id' => $admin->id]);
    }

    public function test_inactive_staff_cannot_log_in_and_existing_sessions_are_closed(): void
    {
        $staff = User::factory()->create(['is_active' => false]);

        $this->post(route('login.store'), ['username' => $staff->username, 'password' => 'password']);
        $this->assertGuest();

        $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_can_search_and_paginate_staff(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko', 'username' => 'pemilik']);
        User::factory()->count(16)->create();
        $match = User::factory()->create(['name' => 'Kasir Depan', 'username' => 'kasirdepan', 'email' => 'depan@store.test']);

        $this->actingAs($admin)->get(route('team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/Index')
                ->where('staff.total', 18)
                ->has('staff.data', 15)
                ->has('staff.links'));

        $this->actingAs($admin)->get(route('team.index', ['search' => 'kasirdepan']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('staff.data', 1)
                ->where('staff.data.0.id', $match->id)
                ->where('staff.total', 1)
                ->where('filters.search', 'kasirdepan'));

        $this->actingAs($admin)->get(route('team.index', ['role' => User::ROLE_ADMIN]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('staff.data', 1)
                ->where('staff.data.0.role', User::ROLE_ADMIN));
    }

    public function test_staff_list_filters_by_status_and_flags_open_shifts_and_the_viewer(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko']);
        $onShift = User::factory()->create(['name' => 'Kasir Aktif']);
        User::factory()->create(['name' => 'Kasir Lama', 'is_active' => false]);
        $this->openShiftFor($onShift);

        $this->actingAs($admin)->get(route('team.index', ['status' => 'inactive']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('staff.total', 1)
                ->where('staff.data.0.name', 'Kasir Lama'));
        $this->actingAs($admin)->get(route('team.index', ['status' => 'active']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('staff.total', 2)
                ->where('staff.data.0.name', 'Pemilik Toko')
                ->where('staff.data.0.is_current_user', true)
                ->where('staff.data.0.has_open_shift', false)
                ->where('staff.data.1.name', 'Kasir Aktif')
                ->where('staff.data.1.is_current_user', false)
                ->where('staff.data.1.has_open_shift', true));
    }

    public function test_admin_can_change_staff_password_from_the_staff_form(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->put(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            'password' => 'password-baru-1',
            'password_confirmation' => 'password-baru-1',
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('password-baru-1', $staff->refresh()->password));
        $this->assertDatabaseHas('activity_log', ['subject_type' => User::class, 'subject_id' => $staff->id, 'event' => 'updated', 'causer_id' => $admin->id]);
    }

    public function test_blank_password_on_update_keeps_the_current_password(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->put(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            'name' => 'Nama Baru',
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $staff->refresh();
        $this->assertSame('Nama Baru', $staff->name);
        $this->assertTrue(Hash::check('password', $staff->password));
    }

    public function test_staff_password_change_requires_confirmation_and_min_length(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->from(route('team.index'))->put(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors([
            'password' => 'Kata sandi harus terdiri dari minimal 8 karakter.',
        ]);

        $this->actingAs($admin)->from(route('team.index'))->put(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            'password' => 'password123',
            'password_confirmation' => 'password999',
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors([
            'password' => 'Ulangi kata sandi harus sama dengan kata sandi.',
        ]);

        $this->assertTrue(Hash::check('password', $staff->refresh()->password));
    }

    public function test_non_admin_cannot_update_staff(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->create();

        $this->actingAs($manager)->put(route('team.update', $staff), $this->updatePayload($staff))->assertForbidden();
    }

    public function test_admin_can_save_staff_profile_details(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('team.store'), [
            ...$this->newStaffPayload(),
            'role' => User::ROLE_CASHIER,
            'phone' => '6281234567890',
            'date_of_birth' => '1995-04-12',
            'gender' => User::GENDER_FEMALE,
            'address' => 'Jl. Melati No. 1',
            'city' => 'Medan',
            'post_code' => '20111',
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $staff = User::query()->where('username', 'ManagerToko')->firstOrFail();
        $this->assertSame('6281234567890', $staff->phone);
        $this->assertSame('1995-04-12', $staff->date_of_birth?->format('Y-m-d'));
        $this->assertSame(User::GENDER_FEMALE, $staff->gender);
        $this->assertSame('Medan', $staff->city);
        $this->assertSame([$this->defaultLocationId()], $staff->locations()->pluck('locations.id')->all());
    }

    public function test_cashier_cannot_be_assigned_to_more_than_one_location(): void
    {
        $admin = User::factory()->admin()->create();
        $second = $this->secondLocation();

        $this->actingAs($admin)->post(route('team.store'), [
            ...$this->newStaffPayload(),
            'role' => User::ROLE_CASHIER,
            'location_ids' => [$this->defaultLocationId(), $second->id],
        ])->assertSessionHasErrors([
            'location_ids' => 'Kasir hanya dapat ditempatkan di satu lokasi.',
        ]);

        $this->assertDatabaseMissing('users', ['username' => 'ManagerToko']);
    }

    public function test_non_admin_staff_must_have_a_location(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('team.store'), [
            ...$this->newStaffPayload(),
            'location_ids' => [],
        ])->assertSessionHasErrors([
            'location_ids' => 'Pilih lokasi tempat staf bertugas.',
        ]);
    }

    public function test_manager_can_cover_several_locations_and_switch_between_them(): void
    {
        $admin = User::factory()->admin()->create();
        $second = $this->secondLocation();
        $third = $this->secondLocation('Lokasi C', 'C');

        $this->actingAs($admin)->post(route('team.store'), [
            ...$this->newStaffPayload(),
            'location_ids' => [$this->defaultLocationId(), $second->id],
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $manager = User::query()->where('username', 'ManagerToko')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$this->defaultLocationId(), $second->id],
            $manager->locations()->pluck('locations.id')->all(),
        );
        $this->assertSame($this->defaultLocationId(), $manager->location_id);
        $this->assertFalse($manager->assigned_to_all_locations);

        $this->actingAs($manager)->from(route('dashboard'))
            ->put(route('active-location.update'), ['location_id' => $second->id])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();
        $this->assertSame($second->id, $manager->refresh()->location_id);

        $this->actingAs($manager)->from(route('dashboard'))
            ->put(route('active-location.update'), ['location_id' => $third->id])
            ->assertSessionHasErrors(['location_id' => 'Anda tidak memiliki akses ke lokasi ini.']);
        $this->assertSame($second->id, $manager->refresh()->location_id);
    }

    public function test_removing_the_active_location_moves_a_manager_to_a_remaining_one(): void
    {
        $admin = User::factory()->admin()->create();
        $second = $this->secondLocation();
        $manager = User::factory()->manager()->create(['location_id' => $second->id]);
        $manager->locations()->sync([$this->defaultLocationId(), $second->id]);

        $this->actingAs($admin)->put(route('team.update', $manager), [
            ...$this->updatePayload($manager),
            'location_ids' => [$this->defaultLocationId()],
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $manager->refresh();
        $this->assertSame($this->defaultLocationId(), $manager->location_id);
        $this->assertSame([$this->defaultLocationId()], $manager->locations()->pluck('locations.id')->all());
    }

    public function test_admin_role_covers_every_location_and_clears_assignments(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($admin)->put(route('team.update', $manager), [
            ...$this->updatePayload($manager),
            'role' => User::ROLE_ADMIN,
            'location_ids' => [],
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $manager->refresh();
        $this->assertTrue($manager->assigned_to_all_locations);
        $this->assertSame(0, $manager->locations()->count());
    }

    public function test_staff_list_exposes_locations_for_the_modal(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create(['name' => 'Kasir Satu']);

        $this->actingAs($admin)->get(route('team.index', ['search' => 'Kasir Satu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('staff.data.0.id', $cashier->id)
                ->where('staff.data.0.location_ids', [$this->defaultLocationId()])
                ->where('staff.data.0.assigned_to_all_locations', false)
                ->has('locations', 1)
                ->has('phoneCountries'));
    }

    public function test_admin_can_upload_and_remove_a_staff_photo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->post(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            '_method' => 'put',
            'avatar' => UploadedFile::fake()->image('foto.png', 200, 200),
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $path = $staff->refresh()->avatar;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $this->actingAs($admin)->put(route('team.update', $staff), [
            ...$this->updatePayload($staff),
            'remove_avatar' => true,
        ])->assertRedirect(route('team.index'))->assertSessionHasNoErrors();

        $this->assertNull($staff->refresh()->avatar);
        Storage::disk('public')->assertMissing($path);
    }

    /** @return array<string, mixed> */
    private function newStaffPayload(): array
    {
        return [
            'name' => 'Manager Toko',
            'username' => 'ManagerToko',
            'email' => 'manager@store.test',
            'role' => User::ROLE_MANAGER,
            'location_ids' => [$this->defaultLocationId()],
            'is_active' => true,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }

    /** @return array<string, mixed> */
    private function updatePayload(User $staff): array
    {
        return [
            'name' => $staff->name,
            'username' => $staff->username,
            'email' => $staff->email,
            'role' => $staff->role,
            'location_ids' => $staff->location_id ? [$staff->location_id] : [],
            'is_active' => $staff->is_active,
        ];
    }

    private function openShiftFor(User $cashier): CashierShift
    {
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        return CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $cashier->id,
            'status' => CashierShift::STATUS_OPEN,
            'active_machine_key' => 'pos-machine:'.$machine->id,
            'opening_balance' => 100000,
            'opened_at' => now(),
        ]);
    }

    private function defaultLocationId(): int
    {
        return (int) Location::withoutGlobalScopes()->orderBy('id')->value('id');
    }

    private function secondLocation(string $name = 'Lokasi B', string $code = 'B'): Location
    {
        return Location::withoutGlobalScopes()->create([
            'business_id' => Location::withoutGlobalScopes()->orderBy('id')->value('business_id'),
            'name' => $name,
            'code' => $code,
            'is_active' => true,
        ]);
    }
}
