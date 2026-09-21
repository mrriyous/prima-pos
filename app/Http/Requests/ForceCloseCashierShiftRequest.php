<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ForceCloseCashierShiftRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['notes' => 'alasan'];
    }
}
