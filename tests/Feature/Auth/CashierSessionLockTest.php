<?php

namespace Tests\Feature\Auth;

use App\Models\CashierShift;
use App\Models\CashierTerminalSession;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierSessionLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_idle_login_takes_over_the_same_cashier_and_pos_machine(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $machine = $this->machine('POS-01');
        $otherMachine = $this->machine('POS-02');

        CashierTerminalSession::create([
            'user_id' => $first->id,
            'pos_machine_id' => $machine->id,
            'session_id' => 'idle-first',
        ]);
        CashierTerminalSession::create([
            'user_id' => $first->id,
            'pos_machine_id' => $otherMachine->id,
            'session_id' => 'idle-first-other',
        ]);

        $this->post(route('login.store'), $this->cashierLogin($second, 'POS-01'))
            ->assertRedirect(route('pos.index', absolute: false));

        $this->assertDatabaseHas('cashier_terminal_sessions', [
            'user_id' => $second->id,
            'pos_machine_id' => $machine->id,
        ]);
        $this->assertDatabaseMissing('cashier_terminal_sessions', [
            'session_id' => 'idle-first',
        ]);
        $this->assertDatabaseMissing('cashier_terminal_sessions', [
            'session_id' => 'idle-first-other',
        ]);
    }

    public function test_same_cashier_idle_login_on_another_machine_releases_the_previous_terminal(): void
    {
        $cashier = User::factory()->create();
        $firstMachine = $this->machine('POS-01');
        $this->machine('POS-02');

        CashierTerminalSession::create([
            'user_id' => $cashier->id,
            'pos_machine_id' => $firstMachine->id,
            'session_id' => 'idle-cashier',
        ]);

        $this->post(route('login.store'), $this->cashierLogin($cashier, 'POS-02'))
            ->assertRedirect(route('pos.index', absolute: false));

        $this->assertDatabaseMissing('cashier_terminal_sessions', [
            'session_id' => 'idle-cashier',
        ]);
        $this->assertDatabaseHas('cashier_terminal_sessions', [
            'user_id' => $cashier->id,
            'pos_machine_id' => PosMachine::query()->where('code', 'POS-02')->value('id'),
        ]);
    }

    public function test_open_shift_blocks_other_cashier_but_owner_can_resume_same_machine(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $machine = $this->machine('POS-01');
        $this->machine('POS-02');
        $this->openShift($owner, $machine);
        $shiftId = CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->value('id');

        $this->post(route('login.store'), $this->cashierLogin($other, 'POS-01'))
            ->assertSessionHasErrors('pos_machine_code');
        $this->post(route('login.store'), $this->cashierLogin($owner, 'POS-02'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();

        $this->post(route('login.store'), $this->cashierLogin($owner, 'POS-01'))
            ->assertRedirect(route('pos.index', absolute: false));

        $this->assertAuthenticatedAs($owner);
        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shiftId,
            'user_id' => $owner->id,
            'pos_machine_id' => $machine->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
        $this->assertDatabaseHas('cashier_terminal_sessions', [
            'user_id' => $owner->id,
            'pos_machine_id' => $machine->id,
        ]);
    }

    public function test_closing_a_shift_keeps_the_cashier_logged_in_idle(): void
    {
        $cashier = User::factory()->create();
        $this->machine('POS-01');

        $this->post(route('login.store'), $this->cashierLogin($cashier, 'POS-01'))
            ->assertRedirect(route('pos.index', absolute: false));

        $this->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $this->postJson(route('store-operations.close'), [
            'closing_counted_balance' => 100000,
        ])->assertOk();

        $this->assertAuthenticatedAs($cashier);
        $this->assertDatabaseHas('cashier_terminal_sessions', [
            'user_id' => $cashier->id,
            'pos_machine_id' => PosMachine::query()->where('code', 'POS-01')->value('id'),
        ]);
        $this->get(route('pos.index'))->assertOk();
    }

    public function test_admin_can_stop_an_open_shift_so_the_machine_can_be_used_again(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $next = User::factory()->create();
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

        $this->post(route('logout'));
        $this->post(route('login.store'), $this->cashierLogin($next, 'POS-01'))
            ->assertRedirect(route('pos.index', absolute: false));
        $this->postJson(route('store-operations.open'), ['opening_balance' => 50000])
            ->assertOk();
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

    /** @return array{username: string, password: string, portal: string, pos_machine_code: string} */
    private function cashierLogin(User $user, string $code): array
    {
        return [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => $code,
        ];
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
