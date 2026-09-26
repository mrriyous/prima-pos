<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class SaleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'completed_at' => $this->formatLocalTime('completed_at', 'd F Y, H:i'),
            'cashier' => $this->cashier->name,
            'pos_machine' => $this->shift->posMachine->name,
            'subtotal' => (float) $this->subtotal,
            'subtotal_formatted' => CashierShift::formatRupiah($this->subtotal),
            'discount' => (float) $this->discount,
            'discount_formatted' => CashierShift::formatRupiah($this->discount),
            'item_discount' => (float) $this->item_discount_amount,
            'receipt_discount' => (float) $this->receipt_discount_amount,
            'receipt_discount_percentage' => $this->receipt_discount_percentage === null ? null : (float) $this->receipt_discount_percentage,
            'total' => (float) $this->total,
            'total_formatted' => CashierShift::formatRupiah($this->total),
            'amount_paid_formatted' => CashierShift::formatRupiah($this->amount_paid),
            'change_amount' => (float) $this->change_amount,
            'change_amount_formatted' => CashierShift::formatRupiah($this->change_amount),
            'payment_method' => $this->payment_method,
            'payment_method_label' => $this->payment_label,
            'payment_reference' => $this->payment_reference,
            'payment_fields' => $this->resource->paymentFieldEntries(),
            'items' => $this->items->map(fn (SaleItem $item): array => [
                'name' => $item->product_name,
                'barcode' => $item->barcode,
                'unit' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price_formatted' => CashierShift::formatRupiah($item->unit_price),
                'subtotal_formatted' => CashierShift::formatRupiah($item->subtotal),
                'discount' => (float) $item->total_discount_amount,
                'discount_formatted' => CashierShift::formatRupiah($item->total_discount_amount),
                'total_formatted' => CashierShift::formatRupiah($item->net_subtotal),
            ])->values()->all(),
        ];
    }
}
