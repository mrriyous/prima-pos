<?php

namespace App\Http\Requests;

use App\Rules\AvailableBarcode;
use Illuminate\Http\UploadedFile;

/** A new product starts with its base unit; more units and barcodes are added on the edit page. */
class StoreProductRequest extends SaveProductRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'unit_name' => ['required', 'string', 'max:100'],
            'unit_abbreviation' => ['required', 'string', 'max:20'],
            'price' => ['required', 'numeric', 'min:0'],
            'price_wholesale' => ['required', 'numeric', 'min:0'],
            'allows_decimal_quantity' => ['sometimes', 'boolean'],
            'barcode' => ['nullable', 'string', 'max:100', new AvailableBarcode],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $barcode = trim((string) $this->input('barcode'));
        $this->merge([
            'unit_name' => trim((string) $this->input('unit_name')),
            'unit_abbreviation' => trim((string) $this->input('unit_abbreviation')),
            'barcode' => $barcode === '' ? null : $barcode,
        ]);
    }

    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'unit_name' => 'nama satuan', 'unit_abbreviation' => 'singkatan satuan',
            'price' => 'harga jual', 'price_wholesale' => 'harga grosir', 'barcode' => 'barcode',
        ];
    }

    /** @return array{name: string, sku: string, cost_price: float, product_category_id: int|null, minimum_stock: float, is_active: bool, image: UploadedFile|null, image_crop: array{left: float, top: float, width: float, height: float}|null, remove_image: bool, unit_name: string, unit_abbreviation: string, price: float, price_wholesale: float, allows_decimal_quantity: bool, barcode: string|null} */
    public function productData(): array
    {
        $validated = $this->validated();

        return [
            ...parent::productData(),
            'unit_name' => (string) $validated['unit_name'],
            'unit_abbreviation' => (string) $validated['unit_abbreviation'],
            'price' => (float) $validated['price'],
            'price_wholesale' => (float) $validated['price_wholesale'],
            'allows_decimal_quantity' => $this->boolean('allows_decimal_quantity'),
            'barcode' => isset($validated['barcode']) ? (string) $validated['barcode'] : null,
        ];
    }
}
