<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\SaleReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin SaleReturn */
class SaleReturnListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'original_invoice_number' => $this->original_invoice_number,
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
            'local_date_formatted' => $this->local_date?->translatedFormat('d M Y')
                ?? $this->formatLocalTime('processed_at', 'd M Y'),
            'local_time_formatted' => filled($this->local_time)
                ? Carbon::parse('2000-01-01 '.$this->local_time)->format('H:i')
                : $this->formatLocalTime('processed_at', 'H:i', false),
            'location' => $this->location_name,
            'location_code' => $this->location_code,
            'cashier' => $this->cashier_name,
            'pos_machine' => $this->pos_machine_name,
            'pos_machine_code' => $this->pos_machine_number,
            'items_count' => $this->items->count(),
            'quantity' => (float) $this->items->sum('quantity'),
            'refund_method' => $this->refund_method,
            'refund_method_label' => $this->refund_method === 'cash' ? 'Tunai' : 'Transfer bank',
            'total_amount' => (float) $this->total_amount,
            'total_amount_formatted' => CashierShift::formatRupiah($this->total_amount),
        ];
    }
}
