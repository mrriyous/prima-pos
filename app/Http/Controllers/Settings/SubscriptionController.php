<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\CashierShift;
use App\Models\SubscriptionPurchase;
use App\Models\SubscriptionPurchasePayment;
use App\Models\User;
use App\Services\Mayar\MayarException;
use App\Services\Mayar\MayarPaymentService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
    public function edit(Request $request, SubscriptionService $subscriptions): InertiaResponse
    {
        $business = $this->business();
        $user = $request->user();
        $setting = BusinessSetting::query()->orderBy('id')->first();

        return Inertia::render('settings/Subscription', [
            'subscription' => $subscriptions->summary($business),
            'minimumSeats' => max(1, $subscriptions->activeSeatCount($business)),
            'billing' => [
                'name' => $setting?->name ?: $business->name,
                'email' => $user instanceof User ? $user->email : null,
                'address' => $setting?->address,
            ],
            'invoices' => SubscriptionPurchase::query()
                ->where('business_id', $business->id)
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(function (SubscriptionPurchase $purchase): array {
                    return [
                        'id' => $purchase->id,
                        'transaction_number' => $purchase->transaction_number,
                        'seat_quantity' => $purchase->seat_quantity,
                        'seat_delta' => $purchase->seat_delta,
                        'purchase_type' => $purchase->purchase_type,
                        'billing_cycle' => $purchase->billing_cycle,
                        'description' => $purchase->description,
                        'price' => $purchase->price,
                        'price_formatted' => $purchase->price_formatted,
                        'status' => $purchase->status,
                        'status_label' => $purchase->status_label,
                        'created_at' => $purchase->created_at?->toIso8601String(),
                        'created_at_display' => $purchase->created_at_display,
                        'purchase_url' => route('subscription.purchase', $purchase->transaction_number),
                    ];
                })
                ->values(),
        ]);
    }

    public function quote(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $business = $this->business();
        $minimum = max(1, $subscriptions->activeSeatCount($business));
        $validated = $request->validate([
            'seat_quantity' => ['required', 'integer', 'min:'.$minimum, 'max:100'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
        ], [
            'seat_quantity.min' => 'Jumlah mesin tidak boleh kurang dari mesin yang sudah ada.',
        ]);

        $quote = $subscriptions->quotePurchase(
            $business,
            (int) $validated['seat_quantity'],
            $validated['billing_cycle'] ?? SubscriptionService::BILLING_MONTHLY,
        );

        $periodEndsAt = $quote['billing_period_ends_at'];

        return response()->json([
            ...$quote,
            'price_formatted' => CashierShift::formatRupiah($quote['price']),
            'billing_period_ends_at_display' => $periodEndsAt instanceof Carbon
                ? $periodEndsAt->locale('id')->translatedFormat('j F Y')
                : '—',
            'billing_period_starts_at' => $quote['billing_period_starts_at']?->toIso8601String(),
            'billing_period_ends_at' => $periodEndsAt?->toIso8601String(),
        ]);
    }

    public function checkout(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $user = $request->user();
        $business = $this->business();
        abort_unless($user instanceof User, 403);

        $minimum = max(1, $subscriptions->activeSeatCount($business));
        $validated = $request->validate([
            'seat_quantity' => ['required', 'integer', 'min:'.$minimum, 'max:100'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
        ], [
            'seat_quantity.min' => 'Jumlah mesin tidak boleh kurang dari mesin yang sudah ada.',
        ]);

        $seats = (int) $validated['seat_quantity'];
        $quote = $subscriptions->quotePurchase(
            $business,
            $seats,
            $validated['billing_cycle'] ?? SubscriptionService::BILLING_MONTHLY,
        );

        $purchase = DB::transaction(function () use ($user, $business, $quote): SubscriptionPurchase {
            $existing = $this->reusablePurchase(
                $business->id,
                $quote,
            );
            if ($existing instanceof SubscriptionPurchase) {
                return $existing;
            }

            return SubscriptionPurchase::query()->create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                ...$quote,
                'currency' => 'IDR',
                'status' => SubscriptionPurchase::STATUS_PENDING,
            ]);
        });

        return redirect()->route('subscription.purchase', $purchase->transaction_number);
    }

    public function purchase(string $transactionNumber): InertiaResponse
    {
        $purchase = $this->findPurchase($transactionNumber);
        $payment = $this->reusablePayment($purchase);

        return Inertia::render('settings/SubscriptionPurchase', [
            'purchase' => [
                'transaction_number' => $purchase->transaction_number,
                'purchase_type' => $purchase->purchase_type,
                'description' => $purchase->description,
                'previous_seat_quantity' => $purchase->previous_seat_quantity,
                'seat_quantity' => $purchase->seat_quantity,
                'seat_delta' => $purchase->seat_delta,
                'billing_cycle' => $purchase->billing_cycle,
                'billing_cycle_name' => $purchase->billing_cycle_name,
                'price_formatted' => $purchase->price_formatted,
                'status' => $purchase->status,
                'status_label' => $purchase->status_label,
                'proration_days' => $purchase->proration_days,
                'billing_period_days' => $purchase->billing_period_days,
                'billing_period_ends_at_display' => $purchase->billing_period_ends_at?->locale('id')->translatedFormat('j F Y'),
                'payment_ready' => $payment !== null,
            ],
        ]);
    }

    public function pay(
        Request $request,
        string $transactionNumber,
        MayarPaymentService $mayar,
    ): Response|RedirectResponse {
        $user = $request->user();
        $business = $this->business();
        abort_unless($user instanceof User, 403);

        $purchase = $this->findPurchase($transactionNumber);
        if (! $purchase->isPending()) {
            return redirect()->route('subscription.edit');
        }

        try {
            $url = DB::transaction(function () use ($purchase, $user, $business, $mayar): string {
                return $this->reusablePayment($purchase)?->mayar_link
                    ?? $mayar->createLink($purchase, $user, $business);
            });
        } catch (MayarException $exception) {
            return back()->withErrors([
                'payment' => $exception->getMessage() === 'Mayar is not configured.'
                    ? 'Pembayaran belum tersedia.'
                    : 'Pembayaran belum dapat dibuat. Coba lagi.',
            ]);
        }

        return Inertia::location($url);
    }

    private function business(): Business
    {
        $business = app(TenantContext::class)->business();
        abort_unless($business instanceof Business, 403);

        return $business;
    }

    /**
     * @param  array{
     *     purchase_type: string,
     *     seat_quantity: int,
     *     seat_delta: int,
     *     price: int,
     *     billing_cycle: string,
     *     proration_days: int|null,
     *     billing_period_ends_at: Carbon|null
     * }  $quote
     */
    private function reusablePurchase(int $businessId, array $quote): ?SubscriptionPurchase
    {
        return SubscriptionPurchase::query()
            ->where('business_id', $businessId)
            ->where('purchase_type', $quote['purchase_type'])
            ->where('status', SubscriptionPurchase::STATUS_PENDING)
            ->where('seat_quantity', $quote['seat_quantity'])
            ->where('seat_delta', $quote['seat_delta'])
            ->where('price', $quote['price'])
            ->where('billing_cycle', $quote['billing_cycle'])
            ->where('proration_days', $quote['proration_days'])
            ->where('billing_period_ends_at', $quote['billing_period_ends_at'])
            ->where('created_at', '>', now()->subDay())
            ->latest('id')
            ->first();
    }

    private function findPurchase(string $transactionNumber): SubscriptionPurchase
    {
        return SubscriptionPurchase::query()
            ->where('business_id', $this->business()->id)
            ->where('transaction_number', $transactionNumber)
            ->firstOrFail();
    }

    private function reusablePayment(SubscriptionPurchase $purchase): ?SubscriptionPurchasePayment
    {
        return SubscriptionPurchasePayment::query()
            ->where('subscription_purchase_id', $purchase->id)
            ->where('status', SubscriptionPurchasePayment::STATUS_PENDING)
            ->where('expired_at', '>', now())
            ->whereNotNull('mayar_link')
            ->latest('id')
            ->first();
    }
}
