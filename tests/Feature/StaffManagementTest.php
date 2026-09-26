<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
        $this->assertDatabaseHas('activity_log', ['description' => 'Akun staf dibuat']);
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
            'is_active' => false,
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_ADMIN, $admin->refresh()->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_deactivating_cashier_closes_open_shift_and_revokes_access(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $shiftId = $this->actingAs($cashier)->postJson(route('store-operations.open'), ['opening_balance' => 100000])
            ->assertOk()->json('shift.id');

        $payload = ['name' => $cashier->name, 'username' => $cashier->username, 'email' => $cashier->email, 'role' => $cashier->role, 'is_active' => false];
        $this->actingAs($admin)->put(route('team.update', $cashier), $payload)
            ->assertRedirect(route('team.index'));

        $this->assertNotSoftDeleted('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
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
        $this->assertDatabaseHas('activity_log', ['description' => 'Akun staf diarsipkan']);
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

    public function test_admin_can_change_staff_password(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->put(route('team.password.update', $staff), [
            'password' => 'password-baru-1',
            'password_confirmation' => 'password-baru-1',
        ])->assertRedirect(route('team.index'));

        $this->assertTrue(Hash::check('password-baru-1', $staff->refresh()->password));
        $this->assertDatabaseHas('activity_log', ['description' => 'Kata sandi staf diubah']);
    }

    public function test_staff_password_change_requires_confirmation_and_min_length(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create();

        $this->actingAs($admin)->from(route('team.index'))->put(route('team.password.update', $staff), [
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors([
            'password' => 'Kata sandi harus terdiri dari minimal 8 karakter.',
        ]);

        $this->actingAs($admin)->from(route('team.index'))->put(route('team.password.update', $staff), [
            'password' => 'password123',
            'password_confirmation' => 'password999',
        ])->assertRedirect(route('team.index'))->assertSessionHasErrors([
            'password' => 'Ulangi kata sandi harus sama dengan kata sandi baru.',
        ]);

        $this->assertTrue(Hash::check('password', $staff->refresh()->password));
    }

    public function test_non_admin_cannot_change_staff_password(): void
    {
        $manager = User::factory()->manager()->create();
        $staff = User::factory()->create();

        $this->actingAs($manager)->put(route('team.password.update', $staff), [
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertForbidden();
    }

    /** @return array<string, string> */
    private function newStaffPayload(): array
    {
        return [
            'name' => 'Manager Toko',
            'username' => 'ManagerToko',
            'email' => 'manager@store.test',
            'role' => User::ROLE_MANAGER,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }
}
