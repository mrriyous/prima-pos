<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentMethodRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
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
            'is_active' => 'status aktif',
            'fields' => 'field pembayaran',
            'fields.*.label' => 'label field',
            'fields.*.required' => 'status field',
        ];
    }
}
