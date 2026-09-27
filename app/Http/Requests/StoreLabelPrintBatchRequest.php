<?php

namespace App\Http\Requests;

use App\Models\LabelPrintBatch;
use App\Services\Catalog\LabelPrintingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLabelPrintBatchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label_type' => ['required', Rule::in([
                LabelPrintBatch::TYPE_PRODUCT_BARCODE,
                LabelPrintBatch::TYPE_SHELF_PRICE,
                LabelPrintBatch::TYPE_PRODUCT_INFO,
            ])],
            'template' => ['required', Rule::in(array_keys(LabelPrintingService::TEMPLATES))],
            'options' => ['required', 'array'],
            'options.show_name' => ['required', 'boolean'],
            'options.show_price' => ['required', 'boolean'],
            'options.show_unit' => ['required', 'boolean'],
            'options.show_sku' => ['required', 'boolean'],
            'options.show_barcode' => ['required', 'boolean'],
            'options.show_barcode_number' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_unit_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $total = 0;
            $items = $this->input('items', []);
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (is_array($item)) {
                        $total += (int) ($item['quantity'] ?? 0);
                    }
                }
            }
            if ($total > 1000) {
                $validator->errors()->add('items', 'Satu batch maksimal berisi 1.000 label.');
            }
        }];
    }

    /** @return array{label_type: string, template: string, options: array<string, bool>, items: array<int, array{product_unit_id: int, quantity: int}>} */
    public function batchData(): array
    {
        $validated = $this->validated();
        $rawOptions = is_array($validated['options']) ? $validated['options'] : [];
        $options = [];
        foreach (['show_name', 'show_price', 'show_unit', 'show_sku', 'show_barcode', 'show_barcode_number'] as $key) {
            $options[$key] = (bool) ($rawOptions[$key] ?? false);
        }
        if (! $options['show_barcode']) {
            $options['show_barcode_number'] = false;
        }
        $items = [];
        foreach ($validated['items'] as $item) {
            $items[] = [
                'product_unit_id' => (int) $item['product_unit_id'],
                'quantity' => (int) $item['quantity'],
            ];
        }

        return [
            'label_type' => (string) $validated['label_type'],
            'template' => (string) $validated['template'],
            'options' => $options,
            'items' => $items,
        ];
    }

    public function attributes(): array
    {
        return [
            'label_type' => 'jenis label',
            'template' => 'template label',
            'items' => 'produk',
            'items.*.product_unit_id' => 'satuan produk',
            'items.*.quantity' => 'jumlah label',
        ];
    }
}
