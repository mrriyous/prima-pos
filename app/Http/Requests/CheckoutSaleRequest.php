<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutSaleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        $this->merge([
            'discount' => $this->input('discount') === null ? 0 : $this->input('discount'),
            'items' => array_map(function (mixed $item): mixed {
                if (! is_array($item) || (array_key_exists('discount', $item) && $item['discount'] !== null)) {
                    return $item;
                }

                $item['discount'] = 0;

                return $item;
            }, $items),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', 'string', 'max:40'],
            'payment_reference' => ['nullable', 'string', 'max:150'],
            'payment_fields' => ['nullable', 'array'],
            'payment_fields.*' => ['nullable', 'string', 'max:150'],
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
            'payment_fields' => 'field pembayaran',
            'amount_received' => 'uang diterima',
        ];
    }
}
