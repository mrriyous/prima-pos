<?php

namespace App\Http\Resources;

use App\Models\SubscriptionPurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An unsaved purchase built from SubscriptionService::quotePurchase().
 *
 * @mixin SubscriptionPurchase
 */
class SubscriptionQuoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'purchase_type' => $this->purchase_type,
            'previous_seat_quantity' => $this->previous_seat_quantity,
            'seat_quantity' => $this->seat_quantity,
            'seat_delta' => $this->seat_delta,
            'price_per_seat' => $this->price_per_seat,
            'price' => $this->price,
            'price_formatted' => $this->price_formatted,
            'billing_cycle' => $this->billing_cycle,
            'proration_days' => $this->proration_days,
            'billing_period_days' => $this->billing_period_days,
            'billing_period_starts_at' => $this->billing_period_starts_at?->toIso8601String(),
            'billing_period_ends_at' => $this->billing_period_ends_at?->toIso8601String(),
            'billing_period_ends_at_display' => $this->billing_period_ends_at_display,
        ];
    }
}
