<?php

namespace Tests\Feature\Auth;

use App\Mail\Auth\EmailVerificationCode;
use App\Models\EmailVerification;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_verifies_email_then_creates_the_first_location_from_onboarding_input(): void
    {
        Mail::fake();
        $payload = [
            'name' => 'Pemilik Toko',
            'email' => 'pemilik@example.com',
            'phone' => '628123456789',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => true,
        ];

        $this->get('/register')->assertOk();
        $this->postJson('/register', $payload)
            ->assertOk()
            ->assertJsonPath('error', false);
        Mail::assertSent(EmailVerificationCode::class);
        $this->assertDatabaseMissing('users', ['email' => 'pemilik@example.com']);

        $code = EmailVerification::query()->where('email', 'pemilik@example.com')->firstOrFail()->verification_code;
        $this->postJson('/register', [...$payload, 'verification_code' => $code])
            ->assertOk()
            ->assertJsonPath('redirect', '/onboarding');

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'pemilik@example.com')->firstOrFail();
        $this->assertNull($user->business_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('628123456789', $user->phone);
        $this->get('/dashboard')->assertRedirect(route('onboarding.show'));

        $this->post('/onboarding', [
            'business_name' => 'PT Maju Jaya',
            'location_name' => 'Toko Maju Makassar',
            'location_code' => 'mks',
            'address' => 'Jl. Mawar No. 10',
            'city' => 'Makassar',
            'zip_code' => '90111',
            'country' => 'Indonesia',
            'timezone' => 'Asia/Makassar',
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        $location = Location::withoutGlobalScopes()->where('business_id', $user->business_id)->firstOrFail();
        $subscription = Subscription::withoutGlobalScopes()->where('business_id', $user->business_id)->firstOrFail();

        $this->assertSame('Toko Maju Makassar', $location->name);
        $this->assertSame('628123456789', $location->phone);
        $this->assertSame('MKS', $location->code);
        $this->assertSame('Jl. Mawar No. 10', $location->address);
        $this->assertSame('Makassar', $location->city);
        $this->assertSame('90111', $location->zip_code);
        $this->assertSame('Indonesia', $location->country);
        $this->assertSame('Asia/Makassar', $location->timezone);
        $this->assertSame(480, $location->timezone_offset);
        $this->assertSame($location->id, $user->location_id);
        $this->assertTrue($user->assigned_to_all_locations);
        $this->assertSame(Subscription::STATUS_TRIALING, $subscription->status);
        $this->assertSame(1, $subscription->seat_quantity);
        $this->assertTrue($subscription->trial_ends_at->between(now()->addDays(13), now()->addDays(15)));
        $this->assertDatabaseHas('pos_machines', [
            'business_id' => $user->business_id,
            'location_id' => $location->id,
            'code' => 'POS-01',
        ]);
        $this->assertDatabaseHas('business_settings', [
            'business_id' => $user->business_id,
            'name' => 'PT Maju Jaya',
            'address' => 'Jl. Mawar No. 10, Makassar, 90111, Indonesia',
            'location_code' => 'MKS',
        ]);
        $this->assertDatabaseHas('inventory_locations', [
            'business_id' => $user->business_id,
            'location_id' => $location->id,
            'name' => 'Toko Maju Makassar',
            'code' => 'MKS',
        ]);
    }

    public function test_onboarding_requires_explicit_location_identity_and_complete_address(): void
    {
        $user = User::withoutEvents(fn () => User::factory()->admin()->create([
            'business_id' => null,
            'location_id' => null,
        ]));

        $this->actingAs($user)
            ->post('/onboarding', [
                'business_name' => 'Toko Maju',
                'timezone' => 'Asia/Jakarta',
            ])
            ->assertSessionHasErrors([
                'location_name',
                'location_code',
                'address',
                'city',
                'zip_code',
                'country',
            ]);

        $this->assertNull($user->fresh()->business_id);
    }

    public function test_wrong_verification_code_does_not_create_an_account(): void
    {
        Mail::fake();
        $payload = [
            'name' => 'Pemilik Toko',
            'email' => 'pemilik@example.com',
            'phone' => '628123456789',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => true,
        ];
        $this->postJson('/register', $payload)->assertOk();

        $this->postJson('/register', [...$payload, 'verification_code' => '000000'])
            ->assertStatus(422)
            ->assertJsonPath('error_type', 'invalid');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'pemilik@example.com']);
    }

    public function test_registration_requires_the_terms_to_be_accepted(): void
    {
        Mail::fake();

        $this->postJson('/register', [
            'name' => 'Pemilik Toko',
            'email' => 'pemilik@example.com',
            'phone' => '628123456789',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => false,
        ])->assertStatus(422)->assertJsonPath('errors.terms.0', 'Setujui Syarat dan Ketentuan serta Kebijakan Privasi.');

        Mail::assertNothingSent();
    }
}
