<?php

namespace App\Services\Mayar;

use App\Models\MayarWebhook;
use App\Models\SubscriptionPurchase;
use App\Models\SubscriptionPurchasePayment;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Throwable;

class MayarWebhookProcessor
{
    public function __construct(
        private readonly MayarClient $client,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function process(MayarWebhook $webhook): void
    {
        try {
            $this->processOrFail($webhook);
        } catch (Throwable $exception) {
            $webhook->markFailed($exception->getMessage());
        }
    }

    private function processOrFail(MayarWebhook $webhook): void
    {
        if ($webhook->event !== MayarWebhook::EVENT_PAYMENT_RECEIVED) {
            $webhook->markIgnored('Event is not payment.received.');

            return;
        }

        $payload = $webhook->payload ?? [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $payment = $this->findPayment($webhook, $data);
        if (! $payment) {
            $webhook->markFailed('No payment found for Mayar payment.');

            return;
        }

        $transactionId = $webhook->mayar_transaction_id
            ?: (is_string($data['transactionId'] ?? null) ? $data['transactionId'] : null)
            ?: (is_string($data['id'] ?? null) ? $data['id'] : null);

        if (! $this->isPaid($data, $transactionId)) {
            return;
        }

        DB::transaction(function () use ($webhook, $payment, $transactionId): void {
            $lockedWebhook = MayarWebhook::query()
                ->pending()
                ->whereKey($webhook->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedWebhook) {
                return;
            }

            $lockedPayment = SubscriptionPurchasePayment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $purchase = SubscriptionPurchase::query()
                ->whereKey($lockedPayment->subscription_purchase_id)
                ->lockForUpdate()
                ->first();

            if (! $purchase) {
                $lockedWebhook->markFailed('Purchase not found for payment.');

                return;
            }

            if ($lockedPayment->isPaid() && $purchase->isPaid()) {
                $lockedWebhook->markProcessed();

                return;
            }

            if (! $lockedPayment->isPaid()) {
                $lockedPayment->update([
                    'status' => SubscriptionPurchasePayment::STATUS_PAID,
                    'mayar_transaction_id' => $transactionId,
                    'paid_at' => now(),
                ]);
            }

            if ($purchase->isPending()) {
                $purchase->update(['status' => SubscriptionPurchase::STATUS_PAID]);
                if ($purchase->purchase_type === SubscriptionPurchase::TYPE_SEAT_ADDITION) {
                    $this->subscriptions->activateSeatAddition(
                        $purchase->business_id,
                        $purchase->seat_quantity,
                        $purchase->transaction_number,
                    );
                } else {
                    $this->subscriptions->activatePaidPeriod(
                        $purchase->business_id,
                        $purchase->seat_quantity,
                        $purchase->billing_cycle,
                        $purchase->transaction_number,
                    );
                }
            }

            $lockedWebhook->markProcessed();
        });
    }

    /** @param  array<string, mixed>  $data */
    private function findPayment(MayarWebhook $webhook, array $data): ?SubscriptionPurchasePayment
    {
        $ids = array_values(array_unique(array_filter([
            $webhook->mayar_transaction_id,
            $webhook->mayar_product_id,
            is_string($data['transactionId'] ?? null) ? $data['transactionId'] : null,
            is_string($data['productId'] ?? null) ? $data['productId'] : null,
            is_string($data['id'] ?? null) ? $data['id'] : null,
        ])));

        if ($ids === []) {
            return null;
        }

        return SubscriptionPurchasePayment::query()
            ->where(function ($query) use ($ids): void {
                $query->whereIn('mayar_transaction_id', $ids)
                    ->orWhereIn('mayar_product_id', $ids);
            })
            ->first();
    }

    /** @param  array<string, mixed>  $data */
    private function isPaid(array $data, ?string $transactionId): bool
    {
        if ($transactionId) {
            $transaction = $this->client->getTransaction($transactionId);
            $status = $transaction['status'] ?? $transaction['transactionStatus'] ?? null;

            return $this->isPaidStatus($status);
        }

        return $this->isPaidStatus($data['status'] ?? null)
            || $this->isPaidStatus($data['transactionStatus'] ?? null);
    }

    private function isPaidStatus(mixed $status): bool
    {
        return in_array(strtolower((string) $status), ['paid', 'success', 'settled', 'completed'], true);
    }
}
