<?php

namespace App\Services;

use App\Models\Business;
use App\Models\PosMachine;
use App\Models\Subscription;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public const PRICE_PER_SEAT = 99000;

    public const TRIAL_DAYS = 14;

    public function current(Business $business): ?Subscription
    {
        return Subscription::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->latest('id')
            ->first();
    }

    public function startTrial(Business $business): Subscription
    {
        return Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_TRIALING,
            'seat_quantity' => 1,
            'price_per_seat' => self::PRICE_PER_SEAT,
            'currency' => 'IDR',
            'trial_ends_at' => now()->addDays(self::TRIAL_DAYS),
        ]);
    }

    public function permitsPosOperations(Business $business): bool
    {
        return $this->current($business)?->permitsPosOperations() ?? false;
    }

    public function seatLimit(Business $business): int
    {
        $subscription = $this->current($business);
        if ($subscription?->provider === 'legacy') {
            return max(1, (int) config('pos.max_active_pos_machines', 2));
        }

        if (! $subscription) {
            return 1;
        }

        return max(1, $subscription->seat_quantity);
    }

    public function activeSeatCount(Business $business): int
    {
        return PosMachine::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->whereNull('deleted_at')
            ->count();
    }

    public function assertSeatAvailable(Business $business): void
    {
        if ($this->activeSeatCount($business) < $this->seatLimit($business)) {
            return;
        }

        throw ValidationException::withMessages([
            'code' => $this->seatLimitMessage($business),
        ]);
    }

    public function seatLimitMessage(Business $business): string
    {
        $limit = $this->seatLimit($business);

        return "Paket Anda mencakup {$limit} mesin POS aktif. Tambah kursi seharga Rp99.000 per bulan untuk menambah mesin.";
    }

    /** @return array<string, mixed> */
    public function summary(Business $business): array
    {
        $subscription = $this->current($business);

        if (! $subscription) {
            return [
                'status' => Subscription::STATUS_EXPIRED,
                'seat_quantity' => 1,
                'active_seats' => $this->activeSeatCount($business),
                'price_per_seat' => self::PRICE_PER_SEAT,
                'trial_ends_at' => null,
                'current_period_ends_at' => null,
                'permits_pos_operations' => false,
            ];
        }

        return [
            'status' => $subscription->status,
            'seat_quantity' => $this->seatLimit($business),
            'active_seats' => $this->activeSeatCount($business),
            'price_per_seat' => self::PRICE_PER_SEAT,
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'current_period_ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
            'permits_pos_operations' => $subscription->permitsPosOperations(),
        ];
    }
}
