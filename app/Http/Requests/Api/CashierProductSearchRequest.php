<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CashierProductSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'query.required' => 'Barcode, SKU, atau nama produk wajib diisi.',
        ];
    }

    public function searchTerm(): string
    {
        return trim((string) $this->validated('query'));
    }
}
