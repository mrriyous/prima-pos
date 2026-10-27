<?php

namespace App\Http\Requests;

use App\Rules\AvailableBarcode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreProductRequest extends SaveProductRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'units' => ['required', 'array', 'min:1', 'max:20'],
            'units.*.name' => ['required', 'string', 'max:100'],
            'units.*.abbreviation' => ['required', 'string', 'max:20'],
            'units.*.conversion_quantity' => ['required', 'numeric', 'min:0.0001', 'max:1000000'],
            'units.*.price' => ['required', 'numeric', 'min:0'],
            'units.*.price_wholesale' => ['required', 'numeric', 'min:0'],
            'units.*.is_default_sale_unit' => ['required', 'boolean'],
            'units.*.is_default_purchase_unit' => ['required', 'boolean'],
            'units.*.allows_decimal_quantity' => ['required', 'boolean'],
            'units.*.barcode' => ['nullable', 'string', 'max:100', 'regex:/^\S+$/', new AvailableBarcode],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $units = collect($this->input('units'));
                foreach (['name' => 'nama', 'abbreviation' => 'singkatan', 'barcode' => 'barcode'] as $field => $label) {
                    $seen = [];
                    foreach ($units as $index => $unit) {
                        $value = Str::lower(trim((string) ($unit[$field] ?? '')));
                        if ($value === '') {
                            continue;
                        }
                        if (isset($seen[$value])) {
                            $validator->errors()->add("units.{$index}.{$field}", ucfirst($label).' satuan tidak boleh sama.');
                        }
                        $seen[$value] = true;
                    }
                }

                foreach (['is_default_sale_unit' => 'Penjualan', 'is_default_purchase_unit' => 'Pembelian'] as $field => $label) {
                    if ($units->where($field, true)->count() !== 1) {
                        $validator->errors()->add('units', "Pilih tepat satu Satuan {$label} Utama.");
                    }
                }

                $sku = Str::lower((string) $this->input('sku'));
                foreach ($units as $index => $unit) {
                    if (Str::lower((string) ($unit['barcode'] ?? '')) === $sku) {
                        $validator->errors()->add("units.{$index}.barcode", 'Barcode tidak boleh sama dengan SKU produk.');
                    }
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $units = $this->input('units');
        if (! is_array($units)) {
            $units = [[
                'name' => $this->input('unit_name'),
                'abbreviation' => $this->input('unit_abbreviation'),
                'conversion_quantity' => 1,
                'price' => $this->input('price'),
                'price_wholesale' => $this->input('price_wholesale'),
                'is_default_sale_unit' => true,
                'is_default_purchase_unit' => true,
                'allows_decimal_quantity' => $this->boolean('allows_decimal_quantity'),
                'barcode' => $this->input('barcode'),
            ]];
        }

        $units = collect($units)->map(function (mixed $unit): mixed {
            if (! is_array($unit)) {
                return $unit;
            }

            $barcode = trim((string) ($unit['barcode'] ?? ''));

            return [
                ...$unit,
                'name' => trim((string) ($unit['name'] ?? '')),
                'abbreviation' => trim((string) ($unit['abbreviation'] ?? '')),
                'barcode' => $barcode === '' ? null : $barcode,
                'is_default_sale_unit' => filter_var($unit['is_default_sale_unit'] ?? false, FILTER_VALIDATE_BOOL),
                'is_default_purchase_unit' => filter_var($unit['is_default_purchase_unit'] ?? false, FILTER_VALIDATE_BOOL),
                'allows_decimal_quantity' => filter_var($unit['allows_decimal_quantity'] ?? false, FILTER_VALIDATE_BOOL),
            ];
        })->all();

        $this->merge(['units' => $units]);
    }

    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'units' => 'satuan', 'units.*.name' => 'nama satuan', 'units.*.abbreviation' => 'singkatan satuan',
            'units.*.conversion_quantity' => 'isi satuan', 'units.*.price' => 'harga jual',
            'units.*.price_wholesale' => 'harga grosir', 'units.*.barcode' => 'barcode',
        ];
    }

    /** @return array{name: string, sku: string, cost_price: float, product_category_id: int|null, minimum_stock: float, is_active: bool, image: UploadedFile|null, image_crop: array{left: float, top: float, width: float, height: float}|null, remove_image: bool, units: list<array{name: string, abbreviation: string, conversion_quantity: float, price: float, price_wholesale: float, is_default_sale_unit: bool, is_default_purchase_unit: bool, allows_decimal_quantity: bool, barcode: string|null}>} */
    public function productData(): array
    {
        $validated = $this->validated();

        return [
            ...parent::productData(),
            'units' => collect($validated['units'])->map(fn (array $unit): array => [
                'name' => (string) $unit['name'],
                'abbreviation' => (string) $unit['abbreviation'],
                'conversion_quantity' => (float) $unit['conversion_quantity'],
                'price' => (float) $unit['price'],
                'price_wholesale' => (float) $unit['price_wholesale'],
                'is_default_sale_unit' => (bool) $unit['is_default_sale_unit'],
                'is_default_purchase_unit' => (bool) $unit['is_default_purchase_unit'],
                'allows_decimal_quantity' => (bool) $unit['allows_decimal_quantity'],
                'barcode' => isset($unit['barcode']) ? (string) $unit['barcode'] : null,
            ])->values()->all(),
        ];
    }
}
