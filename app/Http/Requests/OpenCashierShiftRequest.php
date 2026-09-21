<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpenCashierShiftRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['opening_balance' => ['required', 'numeric', 'min:0', 'max:999999999999.99']];
    }

    public function attributes(): array
    {
        return ['opening_balance' => 'saldo awal'];
    }
}
