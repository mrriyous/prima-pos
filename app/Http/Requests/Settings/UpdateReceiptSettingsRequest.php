<?php

namespace App\Http\Requests\Settings;

use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReceiptSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_STORE) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'receipt_footer' => $this->nullableTrimmed('receipt_footer'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receipt_footer' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'receipt_footer' => 'footer struk',
        ];
    }

    private function nullableTrimmed(string $key): ?string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? null : $value;
    }
}
