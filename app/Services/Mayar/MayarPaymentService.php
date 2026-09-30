<?php

namespace App\Services\Mayar;

use App\Models\Business;
use App\Models\SubscriptionPurchase;
use App\Models\SubscriptionPurchasePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MayarPaymentService
{
    public function __construct(private readonly MayarClient $client) {}

    /** The purchase's open checkout link, or a new one when none is still valid. */
    public function checkoutLink(SubscriptionPurchase $purchase, User $user, Business $business): string
    {
        return DB::transaction(fn (): string => $purchase->reusablePayment->mayar_link
            ?? $this->createLink($purchase, $user, $business));
    }

    public function createLink(SubscriptionPurchase $purchase, User $user, Business $business): string
    {
        $amount = (int) $purchase->price;
        if ($amount <= 0) {
            throw new MayarException('Cannot create a Mayar payment for a zero amount.');
        }

        $email = trim((string) $user->email);
        if ($email === '') {
            throw new MayarException('A billing email is required to create a Mayar payment.');
        }

        $ttlHours = max(1, (int) config('mayar.link_ttl_hours', 24));
        $expiredAt = now()->utc()->addHours($ttlHours);
        if ($purchase->purchase_type === SubscriptionPurchase::TYPE_SEAT_ADDITION
            && $purchase->billing_period_ends_at?->isBefore($expiredAt)) {
            $expiredAt = $purchase->billing_period_ends_at->copy()->utc();
        }
        $payload = [
            'name' => $this->joinName(trim($user->name), trim($business->name)),
            'amount' => $amount,
            'email' => $email,
            'description' => $purchase->purchase_type === SubscriptionPurchase::TYPE_SEAT_ADDITION
                ? "Tambah {$purchase->seat_delta} Mesin POS PrimaPOS"
                : 'Langganan PrimaPOS',
            'expiredAt' => $expiredAt->format('Y-m-d\TH:i:s.000\Z'),
        ];

        $mobile = $this->mobile($user->phone);
        if ($mobile !== null) {
            $payload['mobile'] = $mobile;
        }

        $data = $this->client->createPayment($payload);

        SubscriptionPurchasePayment::query()->create([
            'subscription_purchase_id' => $purchase->id,
            'provider' => SubscriptionPurchasePayment::PROVIDER_MAYAR,
            'status' => SubscriptionPurchasePayment::STATUS_PENDING,
            'amount' => $amount,
            'currency' => $purchase->currency ?: 'IDR',
            'mayar_product_id' => $data['id'],
            'mayar_transaction_id' => is_string($data['transactionId'] ?? null) ? $data['transactionId'] : null,
            'mayar_link' => $data['link'],
            'expired_at' => $expiredAt,
        ]);

        return $data['link'];
    }

    private function joinName(string $buyer, string $company): string
    {
        $parts = [];
        foreach ([$buyer, $company] as $part) {
            if ($part === '' || in_array($part, $parts, true)) {
                continue;
            }
            $parts[] = $part;
        }

        return $parts !== [] ? implode(' - ', $parts) : 'PrimaPOS';
    }

    private function mobile(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        return str_starts_with($digits, '0') ? $digits : '0'.$digits;
    }
}
