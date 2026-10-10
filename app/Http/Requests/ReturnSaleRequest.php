<?php

namespace App\Http\Requests;

use App\Models\SaleReturnItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageSaleReturns() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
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

    public function attributes(): array
    {
        return [
            'notes' => 'catatan retur',
            'items' => 'barang yang dikembalikan',
            'items.*.quantity' => 'jumlah pengembalian',
            'items.*.disposition' => 'kondisi barang',
            'items.*.reason' => 'alasan retur barang',
            'items.*.notes' => 'catatan barang',
        ];
    }
}
