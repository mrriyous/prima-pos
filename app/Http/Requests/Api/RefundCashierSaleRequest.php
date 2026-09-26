<?php

namespace App\Http\Requests\Api;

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
            'manager_username' => ['required', 'string', 'max:100'],
            'manager_password' => ['required', 'string', 'max:255'],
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
            'manager_username' => 'username manager',
            'manager_password' => 'kata sandi manager',
            'reason' => 'alasan pengembalian',
            'items' => 'barang yang dikembalikan',
            'items.*.quantity' => 'jumlah pengembalian',
            'items.*.disposition' => 'kondisi barang',
        ];
    }
}
