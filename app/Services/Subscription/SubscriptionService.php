<?php

namespace App\Services\Subscription;

use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\Subscription;
use App\Models\SubscriptionPurchase;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public const PRICE_PER_SEAT = 99000;

    public const BILLING_MONTHLY = 'monthly';

    public const BILLING_YEARLY = 'yearly';

    public const YEARLY_MONTHS_CHARGED = 10;

    public const TRIAL_DAYS = 14;

    public function current(Business $business): ?Subscription
    {
        return Subscription::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->latest('id')
            ->first();
    }

    public function activatePaidPeriod(
        int $businessId,
        int $seats,
        string $billingCycle,
        string $reference,
    ): Subscription {
        $subscription = Subscription::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->latest('id')
            ->first();

        $renewsCurrentPeriod = $subscription?->status === Subscription::STATUS_ACTIVE
            && $subscription->current_period_ends_at?->isFuture();
        $periodStart = $renewsCurrentPeriod
            ? ($subscription->current_period_starts_at ?? now())
            : now();
        $periodEnd = ($renewsCurrentPeriod ? $subscription->current_period_ends_at : now())->copy();
        $periodEnd = $billingCycle === self::BILLING_YEARLY
            ? $periodEnd->addYear()
            : $periodEnd->addMonth();

        if (! $subscription) {
            return Subscription::withoutGlobalScopes()->create([
                'business_id' => $businessId,
                'status' => Subscription::STATUS_ACTIVE,
                'seat_quantity' => max(1, $seats),
                'price_per_seat' => self::PRICE_PER_SEAT,
                'currency' => 'IDR',
                'billing_cycle' => $billingCycle,
                'current_period_starts_at' => $periodStart,
                'current_period_ends_at' => $periodEnd,
                'provider' => 'mayar',
                'provider_reference' => $reference,
            ]);
        }

        $subscription->forceFill([
            'status' => Subscription::STATUS_ACTIVE,
            'seat_quantity' => max(1, $seats),
            'price_per_seat' => self::PRICE_PER_SEAT,
            'currency' => 'IDR',
            'billing_cycle' => $billingCycle,
            'current_period_starts_at' => $periodStart,
            'current_period_ends_at' => $periodEnd,
            'grace_ends_at' => null,
            'provider' => 'mayar',
            'provider_reference' => $reference,
        ])->save();

        return $subscription;
    }

    public function activateSeatAddition(int $businessId, int $seats, string $reference): Subscription
    {
        $subscription = Subscription::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->latest('id')
            ->lockForUpdate()
            ->firstOrFail();

        $subscription->forceFill([
            'seat_quantity' => max($subscription->seat_quantity, $seats),
            'price_per_seat' => self::PRICE_PER_SEAT,
            'provider' => 'mayar',
            'provider_reference' => $reference,
        ])->save();

        return $subscription;
    }

    /**
     * @return array{
     *     purchase_type: string,
     *     previous_seat_quantity: int,
     *     seat_quantity: int,
     *     seat_delta: int,
     *     price_per_seat: int,
     *     price: int,
     *     billing_cycle: string,
     *     proration_days: int|null,
     *     billing_period_days: int|null,
     *     billing_period_starts_at: Carbon|null,
     *     billing_period_ends_at: Carbon|null
     * }
     */
    public function quotePurchase(
        Business $business,
        int $seats,
        string $billingCycle = self::BILLING_MONTHLY,
        ?Carbon $at = null,
    ): array {
        $at ??= now();
        $subscription = $this->current($business);
        $minimumSeats = max(1, $this->activeSeatCount($business));

        if ($seats < $minimumSeats || $seats > 100) {
            throw ValidationException::withMessages([
                'seat_quantity' => "Jumlah Mesin POS harus antara {$minimumSeats} dan 100.",
            ]);
        }

        if (! in_array($billingCycle, [self::BILLING_MONTHLY, self::BILLING_YEARLY], true)) {
            throw ValidationException::withMessages([
                'billing_cycle' => 'Siklus tagihan tidak valid.',
            ]);
        }

        $isActivePeriod = $subscription?->status === Subscription::STATUS_ACTIVE
            && $subscription->current_period_starts_at !== null
            && $subscription->current_period_ends_at?->isAfter($at);

        if (! $isActivePeriod) {
            $pricePerCycle = $this->pricePerSeatForCycle($billingCycle);

            return [
                'purchase_type' => SubscriptionPurchase::TYPE_ACTIVATION,
                'previous_seat_quantity' => 0,
                'seat_quantity' => $seats,
                'seat_delta' => $seats,
                'price_per_seat' => self::PRICE_PER_SEAT,
                'price' => $seats * $pricePerCycle,
                'billing_cycle' => $billingCycle,
                'proration_days' => null,
                'billing_period_days' => null,
                'billing_period_starts_at' => null,
                'billing_period_ends_at' => null,
            ];
        }

        $currentSeats = max(1, $subscription->seat_quantity);
        $currentBillingCycle = $subscription->billing_cycle ?: self::BILLING_MONTHLY;
        if ($billingCycle !== $currentBillingCycle) {
            throw ValidationException::withMessages([
                'billing_cycle' => 'Penambahan Mesin POS mengikuti siklus langganan yang sedang aktif.',
            ]);
        }
        if ($seats <= $currentSeats) {
            throw ValidationException::withMessages([
                'seat_quantity' => 'Jumlah baru harus lebih besar dari paket Mesin POS saat ini.',
            ]);
        }

        $periodStart = $subscription->current_period_starts_at->copy();
        $periodEnd = $subscription->current_period_ends_at->copy();
        $periodDays = max(1, (int) ceil($periodStart->diffInSeconds($periodEnd) / 86_400));
        $remainingDays = max(1, (int) ceil($at->diffInSeconds($periodEnd) / 86_400));
        $addedSeats = $seats - $currentSeats;
        $proratedSeatPrice = (int) ceil(
            $this->pricePerSeatForCycle($billingCycle) * $remainingDays / $periodDays,
        );

        return [
            'purchase_type' => SubscriptionPurchase::TYPE_SEAT_ADDITION,
            'previous_seat_quantity' => $currentSeats,
            'seat_quantity' => $seats,
            'seat_delta' => $addedSeats,
            'price_per_seat' => self::PRICE_PER_SEAT,
            'price' => $addedSeats * $proratedSeatPrice,
            'billing_cycle' => $billingCycle,
            'proration_days' => $remainingDays,
            'billing_period_days' => $periodDays,
            'billing_period_starts_at' => $periodStart,
            'billing_period_ends_at' => $periodEnd,
        ];
    }

    /**
     * Who the invoice is addressed to: the store's own receipt identity when set, else the business.
     *
     * @return array{name: string, email: string|null, address: string|null}
     */
    public function billingContact(Business $business, User $user): array
    {
        $setting = BusinessSetting::query()->orderBy('id')->first();

        return [
            'name' => $setting?->name ?: $business->name,
            'email' => $user->email,
            'address' => $setting?->address,
        ];
    }

    public function checkout(User $user, Business $business, int $seats, string $billingCycle): SubscriptionPurchase
    {
        return DB::transaction(function () use ($user, $business, $seats, $billingCycle): SubscriptionPurchase {
            Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $quote = $this->quotePurchase($business, $seats, $billingCycle);

            return SubscriptionPurchase::query()
                ->forBusiness($business->id)
                ->matchingPendingQuote($quote)
                ->latest('id')
                ->first()
                ?? SubscriptionPurchase::query()->create([
                    'business_id' => $business->id,
                    'user_id' => $user->id,
                    ...$quote,
                    'currency' => 'IDR',
                    'status' => SubscriptionPurchase::STATUS_PENDING,
                ]);
        });
    }

    public function startTrial(Business $business): Subscription
    {
        return Subscription::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'status' => Subscription::STATUS_TRIALING,
            'seat_quantity' => 1,
            'price_per_seat' => self::PRICE_PER_SEAT,
            'currency' => 'IDR',
            'billing_cycle' => self::BILLING_MONTHLY,
            'trial_ends_at' => now()->addDays(self::TRIAL_DAYS),
        ]);
    }

    /** Open-ended active plan for self-hosted stores provisioned from the console. */
    public function activateManually(Business $business, int $seats): Subscription
    {
        $subscription = $this->current($business) ?? $this->startTrial($business);

        $subscription->forceFill([
            'status' => Subscription::STATUS_ACTIVE,
            'seat_quantity' => max(1, $seats),
            'trial_ends_at' => null,
            'current_period_starts_at' => now(),
            'current_period_ends_at' => null,
            'grace_ends_at' => null,
            'provider' => 'manual',
        ])->save();

        return $subscription;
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

        return "Paket Anda mencakup {$limit} Mesin POS aktif. Tambah kapasitas paket untuk mendaftarkan mesin baru.";
    }

    public function pricePerSeatForCycle(string $billingCycle): int
    {
        return $billingCycle === self::BILLING_YEARLY
            ? self::PRICE_PER_SEAT * self::YEARLY_MONTHS_CHARGED
            : self::PRICE_PER_SEAT;
    }

    /** @return array<string, mixed> */
    public function summary(Business $business): array
    {
        $subscription = $this->current($business);

        if (! $subscription) {
            $expired = new Subscription([
                'status' => Subscription::STATUS_EXPIRED,
                'billing_cycle' => self::BILLING_MONTHLY,
            ]);

            return [
                'status' => $expired->status,
                'status_label' => $expired->status_label,
                'seat_quantity' => 1,
                'active_seats' => $this->activeSeatCount($business),
                'price_per_seat' => self::PRICE_PER_SEAT,
                'annual_price_per_seat' => $this->pricePerSeatForCycle(self::BILLING_YEARLY),
                'annual_discount_percent' => 17,
                'billing_cycle' => self::BILLING_MONTHLY,
                'billing_cycle_period' => $expired->billing_cycle_period,
                'renewal_price' => self::PRICE_PER_SEAT,
                'renewal_price_formatted' => CashierShift::formatRupiah(self::PRICE_PER_SEAT),
                'trial_ends_at' => null,
                'current_period_ends_at' => null,
                'period_ends_at_display' => '—',
                'has_period_end' => false,
                'cycle_labels' => Subscription::cycleLabels(),
                'can_prorate_seat_addition' => false,
                'permits_pos_operations' => false,
            ];
        }

        $billingCycle = $subscription->billing_cycle ?: self::BILLING_MONTHLY;
        $renewalPrice = $subscription->seat_quantity * $this->pricePerSeatForCycle($billingCycle);

        return [
            'status' => $subscription->status,
            'status_label' => $subscription->status_label,
            'seat_quantity' => $this->seatLimit($business),
            'active_seats' => $this->activeSeatCount($business),
            'price_per_seat' => self::PRICE_PER_SEAT,
            'annual_price_per_seat' => $this->pricePerSeatForCycle(self::BILLING_YEARLY),
            'annual_discount_percent' => 17,
            'billing_cycle' => $billingCycle,
            'billing_cycle_period' => $subscription->billing_cycle_period,
            'renewal_price' => $renewalPrice,
            'renewal_price_formatted' => CashierShift::formatRupiah($renewalPrice),
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'current_period_ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
            'period_ends_at_display' => $subscription->period_ends_at_display ?? '—',
            'has_period_end' => $subscription->period_ends_at_display !== null,
            'cycle_labels' => Subscription::cycleLabels(),
            'can_prorate_seat_addition' => $subscription->status === Subscription::STATUS_ACTIVE
                && $subscription->current_period_starts_at !== null
                && $subscription->current_period_ends_at?->isFuture(),
            'permits_pos_operations' => $subscription->permitsPosOperations(),
        ];
    }
}
