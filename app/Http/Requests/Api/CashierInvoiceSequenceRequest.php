<?php

namespace App\Http\Requests\Api;

use App\Facades\Timezone;
use Illuminate\Foundation\Http\FormRequest;

class CashierInvoiceSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** The requested store-local day, defaulting to today at the store. */
    public function localDate(): string
    {
        return $this->validated('date')
            ?? Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');
    }

    public function attributes(): array
    {
        return [
            'date' => 'tanggal',
        ];
    }
}
