<?php

namespace App\Http\Resources\Cashier;

use App\Models\SaleReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SaleReturn */
class RefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'amount' => (float) $this->total_amount,
            'method' => $this->refund_method,
            'method_label' => $this->refund_method === 'cash' ? 'Tunai' : 'Transfer bank',
            'status' => $this->status,
            'reference_number' => $this->payments->first()?->reference_number,
            'original_invoice_number' => $this->original_invoice_number,
            'invoice_number' => $this->original_invoice_number,
            'cashier' => $this->cashier_name,
            'location' => $this->location_name,
            'local_date' => $this->local_date?->format('Y-m-d'),
            'local_time' => $this->local_time,
            'notes' => $this->notes,
            'items' => $this->items->map(function ($item): array {
                $productUnit = $item->saleItem?->productUnit;

                return [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'unit' => $item->unit_name,
                    'is_default_sale_unit' => $productUnit !== null && $productUnit->is_default_sale_unit,
                    'quantity' => (float) $item->quantity,
                    'unit_refund_amount' => (float) $item->unit_refund_amount,
                    'refund_amount' => (float) $item->refund_amount,
                    'disposition' => $item->disposition,
                    'disposition_label' => $item->disposition_label,
                    'reason' => $item->reason,
                    'reason_label' => $item->reason_label,
                    'notes' => $item->notes,
                ];
            })->values(),
        ];
    }
}
