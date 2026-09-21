<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveStockRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_unit_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'product_unit_id' => 'satuan',
            'quantity' => 'jumlah diterima',
            'unit_cost' => 'harga modal per satuan',
            'notes' => 'catatan',
        ];
    }

    public function messages(): array
    {
        return [
            'product_unit_id.required' => 'Pilih satuan setelah memilih produk.',
            'quantity.required' => 'Jumlah diterima wajib diisi.',
            'quantity.gt' => 'Jumlah diterima harus lebih dari 0.',
            'unit_cost.required' => 'Harga modal per satuan wajib diisi.',
        ];
    }
}
