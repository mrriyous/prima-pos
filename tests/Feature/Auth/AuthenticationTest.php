<?php

namespace Tests\Feature\Auth;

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
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->missing('posMachines')
                ->missing('initialPortal'));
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

    public function test_cashiers_cannot_authenticate_on_the_web_portal(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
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

    public function test_legacy_portal_input_cannot_switch_the_web_to_cashier_mode(): void
    {
        $user = User::factory()->manager()->create();

        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'password',
            'portal' => 'cashier',
            'pos_machine_code' => 'POS-01',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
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
}
