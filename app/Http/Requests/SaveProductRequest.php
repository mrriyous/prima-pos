<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($productId)],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'minimum_stock' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'units' => ['required', 'array', 'min:1'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['required', 'string', 'max:100'],
            'units.*.abbreviation' => ['required', 'string', 'max:20'],
            'units.*.conversion_quantity' => ['required', 'numeric', 'min:0.0001'],
            'units.*.price' => ['required', 'numeric', 'min:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:100', 'distinct', Rule::unique('product_barcodes', 'barcode')->where(fn ($query) => $query->whereNull('deleted_at')->when($productId, fn ($q) => $q->where('product_id', '!=', $productId)))],
            'units.*.is_base_unit' => ['required', 'boolean'],
            'units.*.is_default_sale_unit' => ['required', 'boolean'],
            'units.*.is_default_purchase_unit' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $units = $this->input('units');
        if (! is_array($units)) {
            return;
        }

        $this->merge([
            'units' => collect($units)->map(function (mixed $unit): mixed {
                if (! is_array($unit) || ! array_key_exists('barcode', $unit)) {
                    return $unit;
                }
                $barcode = trim((string) $unit['barcode']);
                $unit['barcode'] = $barcode === '' ? null : $barcode;

                return $unit;
            })->all(),
        ]);
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama produk', 'sku' => 'SKU', 'product_category_id' => 'kategori',
            'cost_price' => 'harga modal', 'minimum_stock' => 'stok minimum', 'units' => 'satuan',
            'units.*.name' => 'nama satuan', 'units.*.abbreviation' => 'singkatan satuan',
            'units.*.conversion_quantity' => 'konversi satuan', 'units.*.price' => 'harga jual',
            'units.*.barcode' => 'barcode',
        ];
    }

    /** @return array{name: string, sku: string, cost_price: float, product_category_id?: int|null, minimum_stock: float, is_active: bool, units: array<int, array{id?: int, name: string, abbreviation: string, conversion_quantity: float, price: float, barcode?: string|null, is_base_unit: bool, is_default_sale_unit: bool, is_default_purchase_unit: bool}>} */
    public function productData(): array
    {
        $validated = $this->validated();
        $units = [];
        foreach ((array) $validated['units'] as $unit) {
            if (! is_array($unit)) {
                continue;
            }
            $normalized = [
                'name' => (string) $unit['name'], 'abbreviation' => (string) $unit['abbreviation'],
                'conversion_quantity' => (float) $unit['conversion_quantity'], 'price' => (float) $unit['price'],
                'barcode' => isset($unit['barcode']) && $unit['barcode'] !== '' ? (string) $unit['barcode'] : null,
                'is_base_unit' => (bool) $unit['is_base_unit'], 'is_default_sale_unit' => (bool) $unit['is_default_sale_unit'],
                'is_default_purchase_unit' => (bool) $unit['is_default_purchase_unit'],
            ];
            if (isset($unit['id'])) {
                $normalized['id'] = (int) $unit['id'];
            }
            $units[] = $normalized;
        }

        return [
            'name' => (string) $validated['name'], 'sku' => (string) $validated['sku'],
            'cost_price' => (float) $validated['cost_price'],
            'product_category_id' => isset($validated['product_category_id']) ? (int) $validated['product_category_id'] : null,
            'minimum_stock' => (float) $validated['minimum_stock'], 'is_active' => (bool) $validated['is_active'],
            'units' => $units,
        ];
    }
}
