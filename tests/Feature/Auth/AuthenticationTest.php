<?php

namespace Tests\Feature\Auth;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        PosMachine::create(['name' => 'Mesin Aktif', 'code' => 'POS-01', 'is_active' => true]);
        PosMachine::create(['name' => 'Mesin Nonaktif', 'code' => 'POS-02', 'is_active' => false]);

        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->has('posMachines', 1)
                ->where('posMachines.0.code', 'POS-01')
                ->where('posMachines.0.name', 'Mesin Aktif'));
    }

    public function test_cashier_uses_the_same_login_screen(): void
    {
        $this->get('/cashier/login')->assertNotFound();
        $this->get(route('login'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
    }

    public function test_management_users_can_authenticate_using_the_management_portal()
    {
        $user = User::factory()->manager()->create();

        $response = $this->post(route('login.store'), [
            'username' => strtolower($user->username),
            'password' => 'password',
            'portal' => 'management',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_cashiers_can_authenticate_using_the_cashier_portal(): void
    {
        $user = User::factory()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);

        $response = $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => 'pos-01',
        ]);

        $this->assertAuthenticatedAs($user);
        $this->assertSame($machine->id, session('pos_machine_id'));
        $this->assertSame('POS-01', session('pos_machine_code'));
        $response->assertRedirect(route('pos.index', absolute: false));

        $this->postJson(route('store-operations.open'), ['opening_balance' => 100000])->assertOk();
        $this->assertDatabaseHas('cashier_shifts', [
            'user_id' => $user->id,
            'pos_machine_id' => $machine->id,
        ]);
    }

    public function test_cashier_credentials_are_rejected_by_the_management_portal(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'management',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_management_credentials_are_rejected_by_the_cashier_portal(): void
    {
        $user = User::factory()->manager()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => 'POS-01',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->manager()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'management',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->manager()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
            'portal' => 'management',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->manager()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [strtolower($user->username), '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    public function test_cashier_must_enter_an_active_pos_machine_number(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => 'POS-TIDAK-ADA',
        ])->assertSessionHasErrors('pos_machine_code');

        $response->assertSessionHasInput('portal', 'cashier');
        $response->assertSessionHasInput('username', $user->username);

        $this->assertGuest();
    }

    public function test_cashier_cannot_login_to_a_machine_used_by_another_operator(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $machine = PosMachine::create(['name' => 'Mesin POS 01', 'code' => 'POS-01', 'is_active' => true]);
        CashierShift::create([
            'pos_machine_id' => $machine->id,
            'user_id' => $owner->id,
            'status' => CashierShift::STATUS_OPEN,
            'active_machine_key' => 'pos-machine:'.$machine->id,
            'opening_balance' => 100000,
            'opened_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'username' => $other->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => 'POS-01',
        ])->assertSessionHasErrors('pos_machine_code');

        $this->assertGuest();
    }
}
