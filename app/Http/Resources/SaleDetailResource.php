<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Load with Sale::loadDetails().
 *
 * @mixin Sale
 */
class SaleDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManageReturns = (bool) $user?->canManageSaleReturns();
        $canSuperviseShifts = $user instanceof User && Access::allows($user, Access::SUPERVISE_SHIFTS);

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'completed_at' => $this->presentedLocalTime('d F Y, H:i'),
            'stored_receipt' => $this->firstReceipt?->receipt_text,
            'receipt_date' => $this->presentedLocalTime('d/m/y'),
            'receipt_time' => $this->presentedLocalTime('H:i'),
            'cashier' => $this->cashier->name,
            'cashier_username' => $this->cashier_username,
            'location' => $this->location?->name,
            'location_code' => $this->location_code,
            'pos_machine' => $this->shift->pos_machine_name,
            'pos_machine_code' => $this->shift->pos_machine_code,
            'shift' => [
                'status_label' => $this->shift->status_label,
                'opened_at' => $this->shift->opened_at_formatted,
                'closed_at' => $this->shift->closed_at_formatted,
                'report_url' => $canSuperviseShifts ? $this->shift->report_url : null,
            ],
            'items_count_label' => $this->items_count_label,
            'payments' => $this->payments->map(fn (SalePayment $payment): array => [
                'id' => $payment->id,
                'method' => $payment->method_name,
                'amount_formatted' => CashierShift::formatRupiah($payment->amount),
                'amount_received_formatted' => CashierShift::formatRupiah($payment->amount_received),
                'change_amount' => (float) $payment->change_amount,
                'change_amount_formatted' => CashierShift::formatRupiah($payment->change_amount),
                'reference' => $payment->reference,
                'fields' => $payment->fieldEntries(),
            ]),
            'payment_method' => $this->payment_label,
            'payment_method_value' => $this->paymentMethodCode(),
            'payment_reference' => $this->paymentReference(),
            'payment_fields' => $this->paymentFieldEntries(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'status_badge_class' => $this->status_badge_class,
            'gross_subtotal' => (float) $this->gross_subtotal,
            'subtotal' => (float) $this->subtotal,
            'subtotal_formatted' => CashierShift::formatRupiah($this->subtotal),
            'discount' => (float) $this->discount,
            'discount_formatted' => CashierShift::formatRupiah($this->discount),
            'item_discount' => (float) $this->item_discount_amount,
            'item_discount_formatted' => CashierShift::formatRupiah($this->item_discount_amount),
            'receipt_discount' => (float) $this->receipt_discount_amount,
            'receipt_discount_formatted' => CashierShift::formatRupiah($this->receipt_discount_amount),
            'receipt_discount_percentage_label' => $this->receipt_discount_percentage_label,
            'discount_reason' => $this->discount_reason,
            'total' => (float) $this->total,
            'total_formatted' => CashierShift::formatRupiah($this->total),
            'amount_paid_formatted' => CashierShift::formatRupiah($this->amountPaid()),
            'change_amount_formatted' => CashierShift::formatRupiah($this->changeAmount()),
            'refunded_amount' => (float) $this->refunded_amount,
            'refunded_amount_formatted' => CashierShift::formatRupiah($this->refunded_amount),
            'refundable_amount_formatted' => CashierShift::formatRupiah($this->net_total),
            'can_return' => $canManageReturns && $this->has_returnable_items,
            'can_void' => $canManageReturns && $this->is_voidable,
            'items' => $this->items->map(fn (SaleItem $item): array => [
                'id' => $item->id,
                'name' => $item->product_name,
                'sku' => $item->product_sku,
                'barcode' => $item->barcode,
                'unit' => $item->unit_name,
                'unit_abbreviation' => $item->productUnit?->abbreviation ?? $item->unit_name,
                'quantity' => (float) $item->quantity,
                'quantity_label' => $item->quantity_label,
                'unit_price' => (float) $item->unit_price,
                'unit_price_formatted' => CashierShift::formatRupiah($item->unit_price),
                'real_price' => (float) ($item->real_price === null ? $item->unit_price : $item->real_price),
                'real_price_formatted' => CashierShift::formatRupiah($item->real_price === null ? $item->unit_price : $item->real_price),
                'is_price_override' => $item->is_price_override,
                'price_type' => $item->price_type,
                'price_type_label' => $item->price_type_label,
                'subtotal' => (float) $item->subtotal,
                'subtotal_formatted' => CashierShift::formatRupiah($item->subtotal),
                'discount' => (float) $item->discount_amount,
                'discount_formatted' => CashierShift::formatRupiah($item->discount_amount),
                'discount_percentage_label' => $item->discount_percentage_label,
                'effective_discount_percentage_label' => $item->effective_discount_percentage_label,
                'discount_reason' => $item->discount_reason,
                'total' => $item->line_total,
                'total_formatted' => CashierShift::formatRupiah($item->line_total),
                'receipt_discount' => (float) $item->receipt_discount_amount,
                'receipt_discount_formatted' => CashierShift::formatRupiah($item->receipt_discount_amount),
                'net_total' => (float) $item->net_subtotal,
                'net_total_formatted' => CashierShift::formatRupiah($item->net_subtotal),
                'returned_quantity' => $item->returned_quantity,
                'returnable_quantity' => $item->returnable_quantity,
                'returnable_quantity_label' => $item->returnable_quantity_label,
            ]),
            'returns' => $this->returns->sortByDesc('processed_at')->values()->map(fn (SaleReturn $saleReturn): array => [
                'id' => $saleReturn->id,
                'receipt_number' => $saleReturn->receipt_number,
                'url' => route('returns.show', $saleReturn),
                'type' => $saleReturn->type,
                'type_label' => $saleReturn->type_label,
                'amount_formatted' => CashierShift::formatRupiah($saleReturn->total_amount),
                'reason' => $saleReturn->reason,
                'processed_at' => $saleReturn->formatLocalTime('processed_at'),
                'processor' => $saleReturn->processor->name,
                'items_summary' => $saleReturn->items_summary,
            ]),
        ];
    }
}
