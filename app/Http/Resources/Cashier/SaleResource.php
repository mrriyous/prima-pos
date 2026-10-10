<?php

namespace App\Http\Resources\Cashier;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A receipt in the cashier app's history and refund screens.
 * Load cashier, payments and items.returnItems.
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'completed_at' => $this->completed_at->toIso8601String(),
            'local_date' => $this->local_date?->format('Y-m-d'),
            'local_time' => $this->local_time,
            'cashier' => $this->cashier->name,
            'location' => $this->location?->name ?? $this->shift?->location_name ?? '',
            'items_count' => $this->items->count(),
            'payment_method' => $this->paymentMethodCode(),
            'payment_label' => $this->payment_label,
            'payment_reference' => $this->paymentReference(),
            'payment_fields' => $this->paymentFieldEntries(),
            'gross_subtotal' => (float) $this->gross_subtotal,
            'subtotal' => (float) $this->subtotal,
            'item_discount' => (float) $this->item_discount_amount,
            'receipt_discount' => (float) $this->receipt_discount_amount,
            'receipt_discount_percentage' => $this->receipt_discount_percentage === null ? null : (float) $this->receipt_discount_percentage,
            'total' => (float) $this->total,
            'amount_paid' => $this->amountPaid(),
            'change' => $this->changeAmount(),
            'refunded_amount' => (float) $this->refunded_amount,
            'refund_references' => $this->returns
                ->sortBy('processed_at')
                ->pluck('receipt_number')
                ->values(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'can_refund' => $this->has_returnable_items,
            'items' => SaleItemResource::collection($this->items)->resolve($request),
        ];
    }
}
