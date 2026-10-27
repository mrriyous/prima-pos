<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\SubscriptionPurchase;
use App\Models\User;
use App\Services\Subscription\ManualSubscriptionPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_submits_manual_transfer_and_operator_activates_subscription(): void
    {
        config([
            'mayar.api_key' => 'test-key',
            'mayar.base_url' => 'https://api.mayar.id/hl/v2',
            'mayar.webhook_token' => 'secret-token',
        ]);

        Http::fake([
            'https://api.mayar.id/hl/v2/payments/create' => Http::response([
                'statusCode' => 200,
                'data' => [
                    'id' => 'prod_1',
                    'link' => 'https://mayar.id/pay/abc',
                    'transactionId' => 'trx_1',
                ],
            ]),
            'https://api.mayar.id/hl/v2/transactions/trx_1' => Http::response([
                'statusCode' => 200,
                'data' => ['id' => 'trx_1', 'status' => 'paid'],
            ]),
        ]);

        $business = Business::query()->create([
            'name' => 'Toko Maju',
            'slug' => 'toko-maju-bayar',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Toko Maju',
            'code' => 'UTAMA',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);
        $owner = User::factory()->admin()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'email' => 'pemilik-bayar@example.com',
            'phone' => '628123456789',
        ]);
        Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_TRIALING,
            'seat_quantity' => 1,
            'price_per_seat' => 99000,
            'currency' => 'IDR',
            'trial_ends_at' => now()->addDays(14),
        ]);

        $this->actingAs($owner)
            ->get(route('subscription.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Subscription')
                ->where('subscription.status', 'trialing')
                ->where('minimumSeats', 1));

        $checkout = $this->actingAs($owner)
            ->post(route('subscription.checkout'), [
                'seat_quantity' => 2,
                'billing_cycle' => 'yearly',
            ]);

        $purchase = SubscriptionPurchase::query()->where('business_id', $business->id)->firstOrFail();
        $checkout->assertRedirect(route('subscription.purchase', $purchase->transaction_number));
        $this->assertSame(2, $purchase->seat_quantity);
        $this->assertSame(SubscriptionPurchase::TYPE_ACTIVATION, $purchase->purchase_type);
        $this->assertSame(2, $purchase->seat_delta);
        $this->assertSame('yearly', $purchase->billing_cycle);
        $this->assertSame(1980000, $purchase->price);
        $this->assertSame(SubscriptionPurchase::STATUS_PENDING, $purchase->status);

        $this->actingAs($owner)
            ->post(route('subscription.checkout'), [
                'seat_quantity' => 2,
                'billing_cycle' => 'yearly',
            ])
            ->assertRedirect(route('subscription.purchase', $purchase->transaction_number));
        $this->assertSame(1, SubscriptionPurchase::query()->where('business_id', $business->id)->count());

        $this->actingAs($owner)
            ->get(route('subscription.purchase', $purchase->transaction_number))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/SubscriptionPurchase')
                ->where('purchase.transaction_number', $purchase->transaction_number)
                ->where('purchase.seat_quantity', 2)
                ->where('purchase.price_formatted', 'Rp 1.980.000')
                ->where('purchase.payment_status', null));

        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://api.mayar.id/hl/v2/payments/create');

        Storage::fake('local');
        $url = route('subscription.purchase.pay', $purchase->transaction_number);
        $this->actingAs($owner)->post($url)->assertSessionHasErrors(['proof', 'sender_name']);
        $this->actingAs($owner)->post($url, [
            'sender_name' => 'Pemilik Toko',
            'proof' => UploadedFile::fake()->create('transfer.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', $purchase->fresh()->status);
        $this->assertSame('trialing', Subscription::withoutGlobalScopes()->where('business_id', $business->id)->first()->status);
        $this->actingAs($owner)->get(route('subscription.purchase', $purchase->transaction_number))
            ->assertInertia(fn (Assert $page) => $page->where('purchase.payment_status', 'under_review')->where('bank.account_number', '5325068083'));
        $this->actingAs($owner)->get(route('subscription.purchase.proof', $purchase->transaction_number))->assertOk();
        $this->actingAs($owner)->post($url, [
            'sender_name' => 'Pemilik Toko', 'proof' => UploadedFile::fake()->create('again.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('payment');
        $this->assertSame(1, $purchase->payments()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->artisan('subscriptions:review', ['transaction' => $purchase->transaction_number, '--reject' => true, '--operator' => 'Alfi', '--note' => 'Nominal belum sesuai'])->assertSuccessful();
        $this->assertSame('rejected', $purchase->fresh()->manualPayment->status);
        $this->actingAs($owner)->post($url, [
            'sender_name' => 'Pemilik Toko', 'proof' => UploadedFile::fake()->create('fixed.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->artisan('subscriptions:review', ['transaction' => $purchase->transaction_number, '--approve' => true, '--operator' => 'Alfi'])->assertSuccessful();
        $end = Subscription::withoutGlobalScopes()->where('business_id', $business->id)->first()->current_period_ends_at;
        $this->artisan('subscriptions:review', ['transaction' => $purchase->transaction_number, '--approve' => true, '--operator' => 'Alfi'])->assertSuccessful();
        $this->assertTrue($end->equalTo(Subscription::withoutGlobalScopes()->where('business_id', $business->id)->first()->current_period_ends_at));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'api.mayar.id'));

        $purchase->refresh();
        $subscription = Subscription::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame(SubscriptionPurchase::STATUS_PAID, $purchase->status);
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertSame(2, $subscription->seat_quantity);
        $this->assertSame('yearly', $subscription->billing_cycle);
        $this->assertSame('manual_bank_transfer', $subscription->provider);
        $this->assertTrue(
            $subscription->current_period_ends_at?->isFuture(),
            'Subscription end: '.($subscription->current_period_ends_at?->toIso8601String() ?? 'null').'; now: '.now()->toIso8601String(),
        );
    }

    public function test_adding_a_pos_machine_mid_period_charges_prorata_without_moving_renewal_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-15 00:00:00', 'UTC'));
        config([
            'mayar.api_key' => 'test-key',
            'mayar.base_url' => 'https://api.mayar.id/hl/v2',
            'mayar.webhook_token' => 'secret-token',
        ]);

        Http::fake([
            'https://api.mayar.id/hl/v2/payments/create' => Http::response([
                'statusCode' => 200,
                'data' => [
                    'id' => 'prod_prorata',
                    'link' => 'https://mayar.id/pay/prorata',
                    'transactionId' => 'trx_prorata',
                ],
            ]),
            'https://api.mayar.id/hl/v2/transactions/trx_prorata' => Http::response([
                'statusCode' => 200,
                'data' => ['id' => 'trx_prorata', 'status' => 'paid'],
            ]),
        ]);

        $business = Business::query()->create([
            'name' => 'Toko Prorata',
            'slug' => 'toko-prorata',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Toko Prorata',
            'code' => 'UTAMA',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);
        $owner = User::factory()->admin()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'email' => 'pemilik-prorata@example.com',
            'phone' => '628123456789',
        ]);
        $periodStart = Carbon::parse('2026-05-01 00:00:00', 'UTC');
        $periodEnd = Carbon::parse('2026-06-01 00:00:00', 'UTC');
        Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_ACTIVE,
            'seat_quantity' => 1,
            'price_per_seat' => 99000,
            'currency' => 'IDR',
            'current_period_starts_at' => $periodStart,
            'current_period_ends_at' => $periodEnd,
        ]);

        $this->actingAs($owner)
            ->getJson(route('subscription.quote', ['seat_quantity' => 2]))
            ->assertOk()
            ->assertJson([
                'purchase_type' => SubscriptionPurchase::TYPE_SEAT_ADDITION,
                'previous_seat_quantity' => 1,
                'seat_quantity' => 2,
                'seat_delta' => 1,
                'price_per_seat' => 99000,
                'price' => 54291,
                'proration_days' => 17,
                'billing_period_days' => 31,
            ]);

        $this->actingAs($owner)
            ->getJson(route('subscription.quote', ['seat_quantity' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('seat_quantity');

        $checkout = $this->actingAs($owner)
            ->post(route('subscription.checkout'), ['seat_quantity' => 2]);

        $purchase = SubscriptionPurchase::query()->where('business_id', $business->id)->firstOrFail();
        $checkout->assertRedirect(route('subscription.purchase', $purchase->transaction_number));
        $this->assertSame(SubscriptionPurchase::TYPE_SEAT_ADDITION, $purchase->purchase_type);
        $this->assertSame(1, $purchase->previous_seat_quantity);
        $this->assertSame(1, $purchase->seat_delta);
        $this->assertSame(54291, $purchase->price);
        $this->assertSame(17, $purchase->proration_days);
        $this->assertSame(31, $purchase->billing_period_days);

        Storage::fake('local');
        $this->actingAs($owner)->post(route('subscription.purchase.pay', $purchase->transaction_number), [
            'sender_name' => 'Pemilik Prorata', 'proof' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        app(ManualSubscriptionPaymentService::class)->review($purchase->transaction_number, 'Alfi', true, 'Mutasi sesuai');
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'api.mayar.id'));

        $subscription = Subscription::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame(2, $subscription->seat_quantity);
        $this->assertTrue($subscription->current_period_starts_at?->equalTo($periodStart));
        $this->assertTrue($subscription->current_period_ends_at?->equalTo($periodEnd));
    }

    public function test_operator_cannot_approve_an_expired_seat_addition(): void
    {
        $business = Business::query()->create(['name' => 'Expired', 'slug' => 'expired-review', 'status' => Business::STATUS_ACTIVE]);
        $user = User::factory()->create(['business_id' => $business->id]);
        $subscription = Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id, 'status' => 'active', 'seat_quantity' => 1,
            'price_per_seat' => 99000, 'currency' => 'IDR', 'billing_cycle' => 'monthly',
            'current_period_starts_at' => now()->subMonth(), 'current_period_ends_at' => now()->subDay(),
        ]);
        $purchase = SubscriptionPurchase::query()->create([
            'business_id' => $business->id, 'user_id' => $user->id,
            'purchase_type' => 'seat_addition', 'previous_seat_quantity' => 1, 'seat_quantity' => 2,
            'seat_delta' => 1, 'price_per_seat' => 99000, 'price' => 10000, 'currency' => 'IDR',
            'billing_cycle' => 'monthly', 'status' => 'pending', 'billing_period_ends_at' => $subscription->current_period_ends_at,
        ]);
        $purchase->payments()->create(['provider' => 'manual_bank_transfer', 'status' => 'under_review', 'amount' => 10000, 'currency' => 'IDR']);
        $this->artisan('subscriptions:review', ['transaction' => $purchase->transaction_number, '--approve' => true, '--operator' => 'Alfi'])->assertFailed();
        $this->assertSame(1, $subscription->fresh()->seat_quantity);
        $this->assertSame('pending', $purchase->fresh()->status);
        $this->assertSame('under_review', $purchase->fresh()->manualPayment->status);
    }

    public function test_purchase_page_is_scoped_to_the_current_business(): void
    {
        $firstBusiness = Business::query()->create([
            'name' => 'Toko Pertama',
            'slug' => 'toko-pertama-purchase',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $firstLocation = Location::withoutGlobalScopes()->create([
            'business_id' => $firstBusiness->id,
            'name' => 'Toko Pertama',
            'code' => 'UTAMA',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);
        $firstOwner = User::factory()->admin()->create([
            'business_id' => $firstBusiness->id,
            'location_id' => $firstLocation->id,
        ]);
        $purchase = SubscriptionPurchase::query()->create([
            'business_id' => $firstBusiness->id,
            'user_id' => $firstOwner->id,
            'purchase_type' => SubscriptionPurchase::TYPE_ACTIVATION,
            'previous_seat_quantity' => 0,
            'seat_quantity' => 1,
            'seat_delta' => 1,
            'price_per_seat' => 99000,
            'price' => 99000,
            'currency' => 'IDR',
            'billing_cycle' => 'monthly',
            'status' => SubscriptionPurchase::STATUS_PENDING,
        ]);

        $secondBusiness = Business::query()->create([
            'name' => 'Toko Kedua',
            'slug' => 'toko-kedua-purchase',
            'status' => Business::STATUS_ACTIVE,
        ]);
        $secondLocation = Location::withoutGlobalScopes()->create([
            'business_id' => $secondBusiness->id,
            'name' => 'Toko Kedua',
            'code' => 'UTAMA',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);
        $secondOwner = User::factory()->admin()->create([
            'business_id' => $secondBusiness->id,
            'location_id' => $secondLocation->id,
        ]);

        $this->actingAs($secondOwner)
            ->get(route('subscription.purchase', $purchase->transaction_number))
            ->assertNotFound();

        $this->actingAs($secondOwner)
            ->post(route('subscription.purchase.pay', $purchase->transaction_number), [
                'sender_name' => 'Other', 'proof' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf'),
            ])->assertNotFound();
        $this->actingAs($secondOwner)->get(route('subscription.purchase.proof', $purchase->transaction_number))->assertNotFound();
    }
}
