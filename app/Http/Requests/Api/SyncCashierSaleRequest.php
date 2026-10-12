<?php

namespace App\Http\Requests\Api;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\ProductUnit;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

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

        // Receipts queued by older app versions send a single `payment` object.
        $payments = $this->input('payments');
        $legacyPayment = $this->input('payment');
        if ($payments === null && is_array($legacyPayment)) {
            $payments = [$legacyPayment];
        }
        if (is_array($payments)) {
            $payments = array_map(function (mixed $payment): mixed {
                if (is_array($payment) && ! array_key_exists('fields', $payment)) {
                    $payment['fields'] = [];
                }

                return $payment;
            }, $payments);
        }

        $this->merge([
            'items' => $items,
            'discount' => $discount,
            'payments' => $payments,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'snapshot_version' => ['sometimes', 'integer', 'in:1,2'],
            'client_receipt_id' => ['required', 'string', 'max:150'],
            'invoice_number' => ['required_with:snapshot_version', 'string', 'max:150', 'regex:/^[A-Z0-9]+$/'],
            'shift_id' => ['required', 'integer'],
            'cashier_id' => ['required', 'integer'],
            'cashier_username' => ['nullable', 'string', 'max:255'],
            'location_code' => ['nullable', 'string', 'max:50'],
            'occurred_at' => ['required', 'date', 'before_or_equal:+5 minutes', 'after:-30 days'],
            'local_date' => ['nullable', 'date_format:Y-m-d'],
            'local_time' => ['nullable', 'date_format:H:i:s'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.product_name' => ['required_with:snapshot_version', 'string', 'max:255'],
            'items.*.sku' => ['required_with:snapshot_version', 'string', 'max:255'],
            'items.*.unit' => ['required_with:snapshot_version', 'string', 'max:50'],
            'items.*.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.unit_price' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'items.*.real_price' => ['required_if:items.*.is_price_override,true', 'nullable', 'numeric', 'min:0'],
            'items.*.is_price_override' => ['nullable', 'boolean'],
            'items.*.price_type' => ['nullable', Rule::in(SaleItem::PRICE_TYPES)],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999', 'decimal:0,'.ProductUnit::SALE_QUANTITY_DECIMALS],
            'items.*.unit_conversion' => ['required_with:snapshot_version', 'nullable', 'numeric', 'gt:0'],
            'items.*.quantity_in_base_unit' => ['required_with:snapshot_version', 'nullable', 'numeric', 'gt:0'],
            'items.*.gross_subtotal' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'items.*.discount_mode' => ['nullable', Rule::in(['amount', 'percent'])],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'items.*.receipt_discount_amount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'items.*.total_discount_amount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'items.*.net_subtotal' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'discount.mode' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount.value' => ['nullable', 'numeric', 'min:0'],
            'discount.amount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'discount.reason' => ['nullable', 'string', 'max:255'],
            // Version 1 sends `subtotal` before item discounts; version 2 sends
            // `gross_subtotal` before and `subtotal` after item discounts.
            'gross_subtotal' => ['required_if:snapshot_version,2', 'numeric', 'min:0'],
            'subtotal' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'item_discount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'total' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'receipt_text' => ['required_with:snapshot_version', 'string', 'max:65535'],
            'payments' => ['required', 'array', 'min:1', 'max:5'],
            'payments.*.method' => ['required', 'string', 'max:40'],
            'payments.*.name' => ['required_with:snapshot_version', 'string', 'max:255'],
            'payments.*.affects_cash_drawer' => ['required_with:snapshot_version', 'boolean'],
            'payments.*.reference' => ['nullable', 'string', 'max:150'],
            'payments.*.fields' => ['nullable', 'array'],
            'payments.*.fields.*' => ['nullable', 'string', 'max:150'],
            'payments.*.field_snapshot' => ['present_with:snapshot_version', 'array'],
            'payments.*.field_snapshot.*.key' => ['required', 'string', 'max:100'],
            'payments.*.field_snapshot.*.label' => ['required', 'string', 'max:150'],
            'payments.*.field_snapshot.*.value' => ['nullable', 'string', 'max:150'],
            'payments.*.amount' => ['required_with:snapshot_version', 'numeric', 'min:0'],
            'payments.*.amount_received' => ['required', 'numeric', 'min:0'],
            'payments.*.change' => ['required_with:snapshot_version', 'numeric', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'client_receipt_id' => 'identitas struk perangkat',
            'occurred_at' => 'waktu transaksi',
            'items' => 'keranjang',
            'items.*.quantity' => 'jumlah produk',
            'payments' => 'pembayaran',
            'payments.*.method' => 'metode pembayaran',
            'payments.*.reference' => 'referensi pembayaran',
            'payments.*.amount_received' => 'uang diterima',
        ];
    }

    /**
     * The shift and cashier that rang up the receipt. The cashier may have been
     * deleted since, because offline receipts can sync days later.
     *
     * @return array{0: CashierShift, 1: User}
     *
     * @throws ValidationException
     */
    public function origin(PosMachine $machine): array
    {
        $cashierId = (int) $this->validated('cashier_id');
        $shift = CashierShift::query()
            ->whereKey((int) $this->validated('shift_id'))
            ->where('user_id', $cashierId)
            ->onMachine($machine->id)
            ->first();
        $cashier = User::withoutGlobalScopes()->withTrashed()->find($cashierId);
        if (! $shift || ! $cashier) {
            throw ValidationException::withMessages([
                'shift_id' => 'Asal Shift transaksi tidak sesuai dengan perangkat ini.',
            ]);
        }

        return [$shift, $cashier];
    }

    /** Stable per device receipt, so a retried upload never creates a second sale. */
    public function idempotencyKey(): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'prima-pos:'.$this->validated('client_receipt_id'))->toString();
    }

    /**
     * Cart lines in the shape SaleCheckoutService expects, for receipts queued
     * by app versions predating the immutable offline snapshot contract.
     *
     * @return array<int, array{product_id: int, product_unit_id: int, barcode: string|null, expected_unit_price: float|null, quantity: int|float, discount: float|int, discount_percentage: float|null, discount_reason: string|null, price_type?: string}>
     */
    public function checkoutItems(): array
    {
        return collect($this->saleData()['items'])->map(function (array $item): array {
            $isPercent = $item['discount_mode'] === 'percent';
            $isPriceOverride = array_key_exists('is_price_override', $item) && $item['is_price_override'];

            return [
                'product_id' => $item['product_id'],
                'product_unit_id' => $item['product_unit_id'],
                'barcode' => $item['barcode'],
                'expected_unit_price' => $isPriceOverride ? $item['real_price'] : $item['unit_price'],
                ...(array_key_exists('is_price_override', $item) ? [
                    'is_price_override' => $isPriceOverride,
                    'override_unit_price' => $isPriceOverride ? $item['unit_price'] : null,
                ] : []),
                'quantity' => $item['quantity'],
                'discount' => $isPercent ? 0 : $item['discount_value'],
                'discount_percentage' => $isPercent ? $item['discount_value'] : null,
                'discount_reason' => $item['discount_reason'],
                ...(isset($item['price_type']) ? ['price_type' => $item['price_type']] : []),
            ];
        })->all();
    }

    /**
     * @return array{
     *   client_receipt_id: string,
     *   invoice_number: string|null,
     *   shift_id: int,
     *   cashier_id: int,
     *   occurred_at: string,
     *   receipt_text: string|null,
     *   local_date: string|null,
     *   local_time: string|null,
     *   items: list<array{product_id: int, product_unit_id: int, product_name: string|null, sku: string|null, unit: string|null, barcode: string|null, unit_price: float|null, quantity: int|float, unit_conversion: float|null, quantity_in_base_unit: float|null, gross_subtotal: float|null, discount_mode: string, discount_value: float, discount_amount: float|null, discount_reason: string|null, receipt_discount_amount: float|null, total_discount_amount: float|null, net_subtotal: float|null, price_type?: string}>,
     *   discount: array{mode: string, value: float, reason: string|null},
     *   payments: list<array{method: string, name: string|null, affects_cash_drawer: bool|null, reference: string|null, fields: array<string, string>, field_snapshot: array<int, mixed>|null, amount: float|null, amount_received: float, change: float|null}>,
     *   snapshot: array{version?: int, gross_subtotal?: float, subtotal: float, item_discount: float, receipt_discount: float, total: float}|null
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
                'product_name' => isset($item['product_name']) ? (string) $item['product_name'] : null,
                'sku' => isset($item['sku']) ? (string) $item['sku'] : null,
                'unit' => isset($item['unit']) ? (string) $item['unit'] : null,
                'barcode' => array_key_exists('barcode', $item) && $item['barcode'] !== null ? (string) $item['barcode'] : null,
                'unit_price' => isset($item['unit_price']) ? (float) $item['unit_price'] : null,
                // Only when sent, so receipts queued before overrides keep their sync fingerprint.
                ...(array_key_exists('real_price', $item) ? ['real_price' => (float) $item['real_price']] : []),
                ...(array_key_exists('is_price_override', $item) ? ['is_price_override' => (bool) $item['is_price_override']] : []),
                'quantity' => SaleItem::normalizeQuantity($item['quantity']),
                'unit_conversion' => isset($item['unit_conversion']) ? (float) $item['unit_conversion'] : null,
                'quantity_in_base_unit' => isset($item['quantity_in_base_unit']) ? (float) $item['quantity_in_base_unit'] : null,
                'gross_subtotal' => isset($item['gross_subtotal']) ? (float) $item['gross_subtotal'] : null,
                'discount_mode' => (string) $item['discount_mode'],
                'discount_value' => (float) $item['discount_value'],
                'discount_amount' => isset($item['discount_amount']) ? (float) $item['discount_amount'] : null,
                'discount_reason' => array_key_exists('discount_reason', $item) && $item['discount_reason'] !== null ? (string) $item['discount_reason'] : null,
                'receipt_discount_amount' => isset($item['receipt_discount_amount']) ? (float) $item['receipt_discount_amount'] : null,
                'total_discount_amount' => isset($item['total_discount_amount']) ? (float) $item['total_discount_amount'] : null,
                'net_subtotal' => isset($item['net_subtotal']) ? (float) $item['net_subtotal'] : null,
                // Only when sent, so receipts queued before price types keep their sync fingerprint.
                ...(isset($item['price_type']) ? ['price_type' => (string) $item['price_type']] : []),
            ];
        }
        $discount = (array) $validated['discount'];
        $payments = [];
        foreach ((array) $validated['payments'] as $payment) {
            $fields = [];
            $rawFields = array_key_exists('fields', $payment) && is_array($payment['fields']) ? $payment['fields'] : [];
            foreach ($rawFields as $key => $value) {
                if (! is_scalar($value) && $value !== null) {
                    continue;
                }
                $fields[(string) $key] = trim((string) $value);
            }
            $payments[] = [
                'method' => (string) $payment['method'],
                'name' => isset($payment['name']) ? (string) $payment['name'] : null,
                'affects_cash_drawer' => isset($payment['affects_cash_drawer']) ? (bool) $payment['affects_cash_drawer'] : null,
                'reference' => array_key_exists('reference', $payment) && $payment['reference'] !== null ? (string) $payment['reference'] : null,
                'fields' => $fields,
                'field_snapshot' => isset($payment['field_snapshot']) ? array_values((array) $payment['field_snapshot']) : null,
                'amount' => isset($payment['amount']) ? (float) $payment['amount'] : null,
                'amount_received' => (float) $payment['amount_received'],
                'change' => isset($payment['change']) ? (float) $payment['change'] : null,
            ];
        }

        return [
            'client_receipt_id' => (string) $validated['client_receipt_id'],
            'invoice_number' => isset($validated['invoice_number']) ? (string) $validated['invoice_number'] : null,
            'shift_id' => (int) $validated['shift_id'],
            'cashier_id' => (int) $validated['cashier_id'],
            'occurred_at' => (string) $validated['occurred_at'],
            'receipt_text' => isset($validated['receipt_text']) ? (string) $validated['receipt_text'] : null,
            'local_date' => isset($validated['local_date']) ? (string) $validated['local_date'] : null,
            'local_time' => isset($validated['local_time']) ? (string) $validated['local_time'] : null,
            'items' => $items,
            'discount' => [
                'mode' => (string) $discount['mode'],
                'value' => (float) $discount['value'],
                'reason' => array_key_exists('reason', $discount) && $discount['reason'] !== null ? (string) $discount['reason'] : null,
            ],
            'payments' => $payments,
            'snapshot' => isset($validated['snapshot_version']) ? [
                // Only for version 2, so version 1 receipts keep their sync fingerprint.
                ...((int) $validated['snapshot_version'] === 2 ? [
                    'version' => 2,
                    'gross_subtotal' => (float) $validated['gross_subtotal'],
                ] : []),
                'subtotal' => (float) $validated['subtotal'],
                'item_discount' => (float) $validated['item_discount'],
                'receipt_discount' => (float) $discount['amount'],
                'total' => (float) $validated['total'],
            ] : null,
        ];
    }
}
