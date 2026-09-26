<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentMethodRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'fields' => ['nullable', 'array', 'max:8'],
            'fields.*.label' => ['required', 'string', 'max:80'],
            'fields.*.required' => ['sometimes', 'boolean'],
            'fields.*.key' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama metode',
            'code' => 'kode metode',
            'fields' => 'field pembayaran',
            'fields.*.label' => 'label field',
            'fields.*.required' => 'status field',
        ];
    }
}
