<?php

namespace App\Http\Resources;

use App\Models\SubscriptionPurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubscriptionPurchase */
class SubscriptionPurchaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'transaction_number' => $this->transaction_number,
            'purchase_type' => $this->purchase_type,
            'description' => $this->description,
            'previous_seat_quantity' => $this->previous_seat_quantity,
            'seat_quantity' => $this->seat_quantity,
            'seat_delta' => $this->seat_delta,
            'billing_cycle' => $this->billing_cycle,
            'billing_cycle_name' => $this->billing_cycle_name,
            'price_formatted' => $this->price_formatted,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'proration_days' => $this->proration_days,
            'billing_period_days' => $this->billing_period_days,
            'billing_period_ends_at_display' => $this->billing_period_ends_at_display,
            'payment_status' => $this->manualPayment?->status,
            'sender_name' => $this->manualPayment?->sender_name,
            'review_note' => $this->manualPayment?->review_note,
            'proof_url' => $this->manualPayment?->proof_path ? route('subscription.purchase.proof', $this->transaction_number) : null,
        ];
    }
}
