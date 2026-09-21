<?php

namespace App\Http\Requests\Api;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncCashierSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_receipt_id' => ['required', 'string', 'max:150'],
            'shift_id' => ['required', 'integer'],
            'occurred_at' => ['required', 'date', 'before_or_equal:+5 minutes', 'after:-30 days'],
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
            'payment.method' => ['required', Rule::in([Sale::PAYMENT_CASH, Sale::PAYMENT_QRIS, Sale::PAYMENT_TRANSFER])],
            'payment.reference' => [
                'nullable',
                Rule::requiredIf(fn (): bool => in_array($this->input('payment.method'), [Sale::PAYMENT_QRIS, Sale::PAYMENT_TRANSFER], true)),
                'string',
                'max:100',
            ],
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
     *   shift_id: int,
     *   occurred_at: string,
     *   items: list<array{product_id: int, product_unit_id: int, barcode: string|null, quantity: int, discount_mode: string, discount_value: float, discount_reason: string|null}>,
     *   discount: array{mode: string, value: float, reason: string|null},
     *   payment: array{method: string, reference: string|null, amount_received: float}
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
                'barcode' => isset($item['barcode']) ? (string) $item['barcode'] : null,
                'quantity' => (int) $item['quantity'],
                'discount_mode' => (string) ($item['discount_mode'] ?? 'amount'),
                'discount_value' => (float) ($item['discount_value'] ?? 0),
                'discount_reason' => isset($item['discount_reason']) ? (string) $item['discount_reason'] : null,
            ];
        }
        $discount = (array) ($validated['discount'] ?? []);
        $payment = (array) $validated['payment'];

        return [
            'client_receipt_id' => (string) $validated['client_receipt_id'],
            'shift_id' => (int) $validated['shift_id'],
            'occurred_at' => (string) $validated['occurred_at'],
            'items' => $items,
            'discount' => [
                'mode' => (string) ($discount['mode'] ?? 'amount'),
                'value' => (float) ($discount['value'] ?? 0),
                'reason' => isset($discount['reason']) ? (string) $discount['reason'] : null,
            ],
            'payment' => [
                'method' => (string) $payment['method'],
                'reference' => isset($payment['reference']) ? (string) $payment['reference'] : null,
                'amount_received' => (float) $payment['amount_received'],
            ],
        ];
    }
}
