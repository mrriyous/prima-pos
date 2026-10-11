<?php

namespace App\Http\Requests\Api;

use App\Models\ProductUnit;
use App\Models\SaleItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HoldCashierTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_hold_id' => ['required', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product' => ['required', 'array'],
            'items.*.product.product_id' => ['required', 'integer'],
            'items.*.product.product_unit_id' => ['required', 'integer'],
            'items.*.product.name' => ['required', 'string', 'max:255'],
            'items.*.product.sku' => ['required', 'string', 'max:100'],
            'items.*.product.unit_name' => ['required', 'string', 'max:100'],
            'items.*.product.unit_abbreviation' => ['nullable', 'string', 'max:100'],
            'items.*.product.barcode' => ['nullable', 'string', 'max:100'],
            'items.*.product.price' => ['required', 'numeric', 'min:0'],
            'items.*.product.wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.product.stock' => ['required', 'numeric'],
            'items.*.product.updated_at' => ['nullable', 'string', 'max:40'],
            'items.*.product.unit_conversion' => ['nullable', 'numeric', 'gt:0'],
            'items.*.product.allows_decimal_quantity' => ['nullable', 'boolean'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999', 'decimal:0,'.ProductUnit::SALE_QUANTITY_DECIMALS],
            'items.*.price_type' => ['nullable', Rule::in(SaleItem::PRICE_TYPES)],
            'items.*.price_override' => ['nullable', 'numeric', 'gt:0'],
            'items.*.discount_mode' => ['required', Rule::in(['amount', 'percent'])],
            'items.*.discount_value' => ['required', 'numeric', 'min:0'],
            'items.*.discount_reason' => ['nullable', 'string', 'max:255'],
            'receipt_discount' => ['required', 'array'],
            'receipt_discount.mode' => ['required', Rule::in(['amount', 'percent'])],
            'receipt_discount.value' => ['required', 'numeric', 'min:0'],
            'receipt_discount.reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items' => 'keranjang',
            'items.*.product.product_id' => 'produk',
            'items.*.product.product_unit_id' => 'satuan produk',
            'items.*.quantity' => 'jumlah produk',
            'items.*.discount_mode' => 'jenis diskon item',
            'items.*.discount_value' => 'nilai diskon item',
            'receipt_discount.mode' => 'jenis diskon',
            'receipt_discount.value' => 'nilai diskon',
        ];
    }
}
