<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueStockRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_unit_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'product_unit_id' => 'satuan',
            'quantity' => 'jumlah keluar',
            'notes' => 'alasan stok keluar',
        ];
    }

    public function messages(): array
    {
        return [
            'product_unit_id.required' => 'Pilih satuan setelah memilih produk.',
            'quantity.required' => 'Jumlah keluar wajib diisi.',
            'quantity.gt' => 'Jumlah keluar harus lebih dari 0.',
            'notes.required' => 'Alasan stok keluar wajib diisi.',
            'notes.min' => 'Alasan stok keluar minimal 5 karakter.',
        ];
    }
}
