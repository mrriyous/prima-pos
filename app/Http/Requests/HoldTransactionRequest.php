<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HoldTransactionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount_mode' => ['required', Rule::in(['amount', 'percent'])],
            'items.*.discount_value' => ['required', 'numeric', 'min:0'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'receipt_discount' => ['required', 'array'],
            'receipt_discount.mode' => ['required', Rule::in(['amount', 'percent'])],
            'receipt_discount.value' => ['required', 'numeric', 'min:0'],
            'receipt_discount.reason' => ['nullable', 'string', 'max:255'],
            'payment' => ['required', 'array'],
            'payment.method' => ['required', 'string', 'max:40'],
            'payment.reference' => ['nullable', 'string', 'max:150'],
            'payment.fields' => ['nullable', 'array'],
            'payment.fields.*' => ['nullable', 'string', 'max:150'],
            'payment.amount_received' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items' => 'keranjang',
            'items.*.product_id' => 'produk',
            'items.*.product_unit_id' => 'satuan produk',
            'items.*.quantity' => 'jumlah produk',
            'items.*.discount_mode' => 'jenis diskon item',
            'items.*.discount_value' => 'nilai diskon item',
            'receipt_discount.mode' => 'jenis diskon struk',
            'receipt_discount.value' => 'nilai diskon struk',
            'payment.method' => 'metode pembayaran',
            'payment.amount_received' => 'uang diterima',
        ];
    }
}
