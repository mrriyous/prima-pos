<?php

namespace App\Http\Requests\Api;

use App\Models\SaleReturnItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundCashierSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'refund_method' => ['required', Rule::in(['cash', 'bank_transfer'])],
            'reference_number' => ['required_if:refund_method,bank_transfer', 'nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.disposition' => ['required', Rule::in([
                SaleReturnItem::DISPOSITION_SELLABLE,
                SaleReturnItem::DISPOSITION_DAMAGED,
                SaleReturnItem::DISPOSITION_EXPIRED,
                SaleReturnItem::DISPOSITION_NOT_RECEIVED,
            ])],
            'items.*.reason' => ['required', Rule::in(['damaged', 'expired', 'wrong_item', 'customer_request', 'other'])],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string, reason: string, notes?: string|null}> */
    public function returnItems(): array
    {
        return $this->validated('items');
    }

    public function attributes(): array
    {
        return [
            'notes' => 'catatan pengembalian',
            'refund_method' => 'metode refund',
            'reference_number' => 'nomor referensi',
            'items' => 'barang yang dikembalikan',
            'items.*.quantity' => 'jumlah pengembalian',
            'items.*.disposition' => 'kondisi barang',
            'items.*.reason' => 'alasan pengembalian barang',
            'items.*.notes' => 'catatan barang',
        ];
    }
}
