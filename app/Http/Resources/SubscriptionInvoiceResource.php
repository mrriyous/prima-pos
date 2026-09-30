<?php

namespace App\Http\Resources;

use App\Models\SubscriptionPurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubscriptionPurchase */
class SubscriptionInvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_number' => $this->transaction_number,
            'seat_quantity' => $this->seat_quantity,
            'seat_delta' => $this->seat_delta,
            'purchase_type' => $this->purchase_type,
            'billing_cycle' => $this->billing_cycle,
            'description' => $this->description,
            'price' => $this->price,
            'price_formatted' => $this->price_formatted,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_display' => $this->created_at_display,
            'purchase_url' => route('subscription.purchase', $this->transaction_number),
        ];
    }
}
