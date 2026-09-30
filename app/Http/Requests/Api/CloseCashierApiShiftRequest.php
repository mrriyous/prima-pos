<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CloseCashierApiShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'report_revision' => ['nullable', 'string', 'size:64'],
            'characters_per_line' => ['sometimes', 'integer', 'in:32,48'],
        ];
    }
}
