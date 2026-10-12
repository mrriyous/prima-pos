<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Rules\AvailableBarcode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveProductUnitRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => ['required', 'string', 'max:20'],
            'conversion_quantity' => [$this->editedUnit()?->is_base_unit ? 'nullable' : 'required', 'numeric', 'min:0.0001', 'max:1000000'],
            'price' => ['required', 'numeric', 'min:0'],
            'price_wholesale' => ['required', 'numeric', 'min:0'],
            'is_default_sale_unit' => ['sometimes', 'boolean'],
            'is_default_purchase_unit' => ['sometimes', 'boolean'],
            'allows_decimal_quantity' => ['sometimes', 'boolean'],
            'barcode' => $this->editedUnit()
                ? ['prohibited']
                : ['nullable', 'string', 'max:100', 'regex:/^\S+$/', new AvailableBarcode($product instanceof Product ? (int) $product->getKey() : null)],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $product = $this->route('product');
            if (! $product instanceof Product || $validator->errors()->isNotEmpty()) {
                return;
            }
            $taken = $product->units()
                ->when($this->editedUnit(), fn ($query, ProductUnit $unit) => $query->whereKeyNot($unit->id))
                ->get(['name', 'abbreviation']);
            if ($taken->contains(fn (ProductUnit $unit): bool => strcasecmp($unit->name, (string) $this->input('name')) === 0)) {
                $validator->errors()->add('name', 'Produk ini sudah punya satuan dengan nama yang sama.');
            }
            if ($taken->contains(fn (ProductUnit $unit): bool => strcasecmp($unit->abbreviation, (string) $this->input('abbreviation')) === 0)) {
                $validator->errors()->add('abbreviation', 'Produk ini sudah punya satuan dengan singkatan yang sama.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'name' => trim((string) $this->input('name')),
            'abbreviation' => trim((string) $this->input('abbreviation')),
        ];
        if ($this->has('barcode')) {
            $barcode = trim((string) $this->input('barcode'));
            $merge['barcode'] = $barcode === '' ? null : $barcode;
        }
        $this->merge($merge);
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama satuan', 'abbreviation' => 'singkatan',
            'conversion_quantity' => 'isi satuan', 'price' => 'harga jual', 'price_wholesale' => 'harga grosir', 'barcode' => 'barcode',
        ];
    }

    public function messages(): array
    {
        return [
            'barcode.regex' => 'Barcode tidak boleh mengandung spasi.',
            'barcode.prohibited' => 'Kelola barcode satuan ini di tab Barcode.',
        ];
    }

    /** @return array{name: string, abbreviation: string, conversion_quantity?: float, price: float, price_wholesale: float, is_default_sale_unit: bool, is_default_purchase_unit: bool, allows_decimal_quantity: bool, barcode?: string|null} */
    public function unitData(): array
    {
        $validated = $this->validated();
        $data = [
            'name' => (string) $validated['name'],
            'abbreviation' => (string) $validated['abbreviation'],
            'price' => (float) $validated['price'],
            'price_wholesale' => (float) $validated['price_wholesale'],
            'is_default_sale_unit' => $this->boolean('is_default_sale_unit'),
            'is_default_purchase_unit' => $this->boolean('is_default_purchase_unit'),
            'allows_decimal_quantity' => $this->boolean('allows_decimal_quantity'),
        ];
        if (isset($validated['conversion_quantity'])) {
            $data['conversion_quantity'] = (float) $validated['conversion_quantity'];
        }
        if (isset($validated['barcode'])) {
            $data['barcode'] = (string) $validated['barcode'];
        }

        return $data;
    }

    private function editedUnit(): ?ProductUnit
    {
        $unit = $this->route('unit');

        return $unit instanceof ProductUnit ? $unit : null;
    }
}
