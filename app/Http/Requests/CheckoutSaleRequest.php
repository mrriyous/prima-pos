<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutSaleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in([Sale::PAYMENT_CASH, Sale::PAYMENT_QRIS, Sale::PAYMENT_TRANSFER])],
            'payment_reference' => [
                'nullable',
                Rule::requiredIf(fn (): bool => in_array($this->input('payment_method'), [Sale::PAYMENT_QRIS, Sale::PAYMENT_TRANSFER], true)),
                'string',
                'max:100',
            ],
            'amount_received' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items' => 'keranjang',
            'idempotency_key' => 'identitas transaksi',
            'items.*.quantity' => 'jumlah produk',
            'items.*.barcode' => 'barcode',
            'items.*.discount' => 'diskon item',
            'items.*.discount_percentage' => 'persentase diskon item',
            'items.*.discount_reason' => 'alasan diskon item',
            'discount' => 'diskon',
            'discount_percentage' => 'persentase diskon struk',
            'discount_reason' => 'alasan diskon',
            'payment_method' => 'metode pembayaran',
            'payment_reference' => 'referensi pembayaran',
            'amount_received' => 'uang diterima',
        ];
    }
}
