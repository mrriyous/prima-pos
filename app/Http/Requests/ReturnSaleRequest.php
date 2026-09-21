<?php

namespace App\Http\Requests;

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
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.disposition' => ['required', Rule::in(['sellable', 'damaged', 'expired', 'quarantine'])],
        ];
    }

    public function attributes(): array
    {
        return [
            'reason' => 'alasan pengembalian',
            'items' => 'barang yang dikembalikan',
            'items.*.quantity' => 'jumlah pengembalian',
            'items.*.disposition' => 'kondisi barang',
        ];
    }
}
