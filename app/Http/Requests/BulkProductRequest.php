<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkProductRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $businessId = $this->user()?->business_id;

        return [
            'product_ids' => ['required', 'array', 'min:1', 'max:100'],
            'product_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where(fn ($query) => $query
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at')),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'product_ids.required' => 'Pilih setidaknya satu produk.',
            'product_ids.min' => 'Pilih setidaknya satu produk.',
            'product_ids.max' => 'Maksimal 100 produk dalam sekali proses.',
            'product_ids.*.exists' => 'Beberapa produk sudah tidak tersedia. Muat ulang halaman lalu coba lagi.',
        ];
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_map('intval', $this->validated('product_ids')));
    }
}
