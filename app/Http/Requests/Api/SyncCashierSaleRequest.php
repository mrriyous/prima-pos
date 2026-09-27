<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncCashierSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (is_array($items)) {
            $items = array_map(function (mixed $item): mixed {
                if (! is_array($item)) {
                    return $item;
                }
                if (! array_key_exists('discount_mode', $item) || $item['discount_mode'] === null) {
                    $item['discount_mode'] = 'amount';
                }
                if (! array_key_exists('discount_value', $item) || $item['discount_value'] === null) {
                    $item['discount_value'] = 0;
                }

                return $item;
            }, $items);
        }

        $discount = $this->input('discount');
        if (! is_array($discount)) {
            $discount = [];
        }
        if (! array_key_exists('mode', $discount) || $discount['mode'] === null) {
            $discount['mode'] = 'amount';
        }
        if (! array_key_exists('value', $discount) || $discount['value'] === null) {
            $discount['value'] = 0;
        }

        $payment = $this->input('payment');
        if (is_array($payment) && ! array_key_exists('fields', $payment)) {
            $payment['fields'] = [];
        }

        $this->merge([
            'items' => $items,
            'discount' => $discount,
            'payment' => $payment,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_receipt_id' => ['required', 'string', 'max:150'],
            'invoice_number' => ['sometimes', 'required', 'string', 'max:150', 'regex:/^[A-Z0-9]+$/'],
            'shift_id' => ['required', 'integer'],
            'cashier_id' => ['required', 'integer'],
            'occurred_at' => ['required', 'date', 'before_or_equal:+5 minutes', 'after:-30 days'],
            'local_date' => ['nullable', 'date_format:Y-m-d'],
            'local_time' => ['nullable', 'date_format:H:i:s'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount_mode' => ['nullable', Rule::in(['amount', 'percent'])],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'discount.mode' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount.value' => ['nullable', 'numeric', 'min:0'],
            'discount.reason' => ['nullable', 'string', 'max:255'],
            'payment.method' => ['required', 'string', 'max:40'],
            'payment.reference' => ['nullable', 'string', 'max:150'],
            'payment.fields' => ['nullable', 'array'],
            'payment.fields.*' => ['nullable', 'string', 'max:150'],
            'payment.amount_received' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'client_receipt_id' => 'identitas struk perangkat',
            'occurred_at' => 'waktu transaksi',
            'items' => 'keranjang',
            'items.*.quantity' => 'jumlah produk',
            'payment.method' => 'metode pembayaran',
            'payment.reference' => 'referensi pembayaran',
            'payment.amount_received' => 'uang diterima',
        ];
    }

    /**
     * @return array{
     *   client_receipt_id: string,
     *   invoice_number: string|null,
     *   shift_id: int,
     *   cashier_id: int,
     *   occurred_at: string,
     *   items: list<array{product_id: int, product_unit_id: int, barcode: string|null, quantity: int, discount_mode: string, discount_value: float, discount_reason: string|null}>,
     *   discount: array{mode: string, value: float, reason: string|null},
     *   payment: array{method: string, reference: string|null, fields: array<string, string>, amount_received: float}
     * }
     */
    public function saleData(): array
    {
        $validated = $this->validated();
        $items = [];
        foreach ((array) $validated['items'] as $item) {
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'product_unit_id' => (int) $item['product_unit_id'],
                'barcode' => array_key_exists('barcode', $item) && $item['barcode'] !== null ? (string) $item['barcode'] : null,
                'quantity' => (int) $item['quantity'],
                'discount_mode' => (string) $item['discount_mode'],
                'discount_value' => (float) $item['discount_value'],
                'discount_reason' => array_key_exists('discount_reason', $item) && $item['discount_reason'] !== null ? (string) $item['discount_reason'] : null,
            ];
        }
        $discount = (array) $validated['discount'];
        $payment = (array) $validated['payment'];
        $fields = [];
        $rawFields = array_key_exists('fields', $payment) && is_array($payment['fields']) ? $payment['fields'] : [];
        foreach ($rawFields as $key => $value) {
            if (! is_scalar($value) && $value !== null) {
                continue;
            }
            $fields[(string) $key] = trim((string) $value);
        }

        return [
            'client_receipt_id' => (string) $validated['client_receipt_id'],
            'invoice_number' => isset($validated['invoice_number']) ? (string) $validated['invoice_number'] : null,
            'shift_id' => (int) $validated['shift_id'],
            'cashier_id' => (int) $validated['cashier_id'],
            'occurred_at' => (string) $validated['occurred_at'],
            'local_date' => isset($validated['local_date']) ? (string) $validated['local_date'] : null,
            'local_time' => isset($validated['local_time']) ? (string) $validated['local_time'] : null,
            'items' => $items,
            'discount' => [
                'mode' => (string) $discount['mode'],
                'value' => (float) $discount['value'],
                'reason' => array_key_exists('reason', $discount) && $discount['reason'] !== null ? (string) $discount['reason'] : null,
            ],
            'payment' => [
                'method' => (string) $payment['method'],
                'reference' => array_key_exists('reference', $payment) && $payment['reference'] !== null ? (string) $payment['reference'] : null,
                'fields' => $fields,
                'amount_received' => (float) $payment['amount_received'],
            ],
        ];
    }
}
