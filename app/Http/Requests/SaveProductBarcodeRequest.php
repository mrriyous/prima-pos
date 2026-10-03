<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Rules\AvailableBarcode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The code itself is fixed once saved; a typo is fixed by deleting the barcode and scanning it again. */
class SaveProductBarcodeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? (int) $product->getKey() : null;
        $creating = ! $this->route('barcode') instanceof ProductBarcode;

        return [
            'barcode' => $creating ? ['required', 'string', 'max:100', 'regex:/^\S+$/', new AvailableBarcode($productId)] : ['prohibited'],
            'product_unit_id' => ['required', 'integer', Rule::exists('product_units', 'id')->where(fn ($query) => $query
                ->where('product_id', $productId)
                ->whereNull('deleted_at'))],
            'label' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $label = trim((string) $this->input('label'));
        $merge = ['label' => $label === '' ? null : $label];
        if ($this->has('barcode')) {
            $merge['barcode'] = trim((string) $this->input('barcode'));
        }
        $this->merge($merge);
    }

    public function attributes(): array
    {
        return ['barcode' => 'barcode', 'product_unit_id' => 'satuan', 'label' => 'keterangan'];
    }

    public function messages(): array
    {
        return [
            'barcode.regex' => 'Barcode tidak boleh mengandung spasi.',
            'barcode.prohibited' => 'Kode barcode tidak bisa diubah. Hapus barcode ini lalu tambahkan yang benar.',
            'product_unit_id.exists' => 'Pilih satuan dari produk ini.',
        ];
    }

    /** @return array{barcode?: string, product_unit_id: int, label: string|null, is_primary: bool} */
    public function barcodeData(): array
    {
        $validated = $this->validated();
        $data = [
            'product_unit_id' => (int) $validated['product_unit_id'],
            'label' => $validated['label'] ?? null,
            'is_primary' => $this->boolean('is_primary'),
        ];
        if (isset($validated['barcode'])) {
            $data['barcode'] = (string) $validated['barcode'];
        }

        return $data;
    }
}
