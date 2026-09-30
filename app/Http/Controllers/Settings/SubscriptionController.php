<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\SubscriptionSeatsRequest;
use App\Http\Resources\SubscriptionInvoiceResource;
use App\Http\Resources\SubscriptionPurchaseResource;
use App\Http\Resources\SubscriptionQuoteResource;
use App\Models\Business;
use App\Models\SubscriptionPurchase;
use App\Services\Mayar\MayarException;
use App\Services\Mayar\MayarPaymentService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function edit(Request $request): InertiaResponse
    {
        $business = $this->business();

        return Inertia::render('settings/Subscription', [
            'subscription' => $this->subscriptions->summary($business),
            'minimumSeats' => max(1, $this->subscriptions->activeSeatCount($business)),
            'billing' => $this->subscriptions->billingContact($business, $request->user()),
            'invoices' => SubscriptionInvoiceResource::collection(
                SubscriptionPurchase::query()->forBusiness($business->id)->latest('id')->limit(20)->get()
            )->resolve($request),
        ]);
    }

    public function quote(SubscriptionSeatsRequest $request): JsonResponse
    {
        $quote = $this->subscriptions->quotePurchase($request->business(), $request->seatQuantity(), $request->billingCycle());

        return response()->json((new SubscriptionQuoteResource(new SubscriptionPurchase($quote)))->resolve($request));
    }

    public function checkout(SubscriptionSeatsRequest $request): RedirectResponse
    {
        $purchase = $this->subscriptions->checkout(
            $request->user(),
            $request->business(),
            $request->seatQuantity(),
            $request->billingCycle(),
        );

        return redirect()->route('subscription.purchase', $purchase->transaction_number);
    }

    public function purchase(Request $request, string $transactionNumber): InertiaResponse
    {
        $purchase = $this->findPurchase($transactionNumber)->load('reusablePayment');

        return Inertia::render('settings/SubscriptionPurchase', [
            'purchase' => (new SubscriptionPurchaseResource($purchase))->resolve($request),
        ]);
    }

    public function pay(Request $request, string $transactionNumber, MayarPaymentService $mayar): Response|RedirectResponse
    {
        $purchase = $this->findPurchase($transactionNumber);
        if (! $purchase->isPending()) {
            return redirect()->route('subscription.edit');
        }

        try {
            $url = $mayar->checkoutLink($purchase, $request->user(), $this->business());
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

    private function findPurchase(string $transactionNumber): SubscriptionPurchase
    {
        return SubscriptionPurchase::query()
            ->forBusiness($this->business()->id)
            ->numbered($transactionNumber)
            ->firstOrFail();
    }
}
