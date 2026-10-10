<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin SaleReturn */
class SaleReturnDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payment = $this->payments->first();

        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'original_invoice_number' => $this->original_invoice_number,
            'sale_url' => route('sales.show', $this->sale),
            'type' => $this->type,
            'type_label' => $this->type_label,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                SaleReturn::STATUS_COMPLETED => 'Selesai',
                SaleReturn::STATUS_PENDING_APPROVAL => 'Menunggu persetujuan',
                SaleReturn::STATUS_REJECTED => 'Ditolak',
                SaleReturn::STATUS_CANCELLED => 'Dibatalkan',
                default => 'Draft',
            },
            'processed_at' => $this->formatLocalTime('processed_at'),
            'local_date_formatted' => $this->local_date?->translatedFormat('d M Y'),
            'local_time_formatted' => filled($this->local_time)
                ? Carbon::parse('2000-01-01 '.$this->local_time)->format('H:i')
                : null,
            'location' => $this->location_name,
            'location_code' => $this->location_code,
            'cashier' => $this->cashier_name,
            'cashier_username' => $this->cashier_username,
            'pos_machine' => $this->pos_machine_name,
            'pos_machine_code' => $this->pos_machine_number,
            'approval_method' => $this->approval_method,
            'approval_method_label' => match ($this->approval_method) {
                SaleReturn::APPROVAL_SUPERVISOR_MODE => 'Mode Supervisor',
                SaleReturn::APPROVAL_MANAGER_ACCOUNT => 'Akun manager',
                default => null,
            },
            'notes' => $this->notes,
            'refund_method' => $this->refund_method,
            'refund_method_label' => $this->refund_method === 'cash' ? 'Tunai' : 'Transfer bank',
            'reference_number' => $payment?->reference_number,
            'payment_status' => $payment?->status,
            'payment_status_label' => $payment?->status === 'completed' ? 'Selesai' : ucfirst((string) $payment?->status),
            'total_amount' => (float) $this->total_amount,
            'total_amount_formatted' => CashierShift::formatRupiah($this->total_amount),
            'items' => $this->items->map(fn (SaleReturnItem $item): array => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'barcode' => $item->barcode,
                'unit' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_refund_amount_formatted' => CashierShift::formatRupiah($item->unit_refund_amount),
                'refund_amount_formatted' => CashierShift::formatRupiah($item->refund_amount),
                'disposition' => $item->disposition,
                'disposition_label' => $item->disposition_label,
                'reason' => $item->reason,
                'reason_label' => $item->reason_label,
                'notes' => $item->notes,
            ])->values(),
        ];
    }
}
