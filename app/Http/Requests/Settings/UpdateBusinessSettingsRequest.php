<?php

namespace App\Http\Requests\Settings;

use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class UpdateBusinessSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_STORE) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'address' => $this->nullableTrimmed('address'),
            'phone' => $this->nullableTrimmed('phone'),
            'location_code' => Str::upper(trim((string) $this->input('location_code'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:50'],
            'location_code' => ['required', 'string', 'min:2', 'max:20', 'regex:/^[A-Z0-9._-]+$/'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama bisnis',
            'address' => 'alamat',
            'phone' => 'telepon',
            'location_code' => 'kode lokasi',
        ];
    }

    private function nullableTrimmed(string $key): ?string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? null : $value;
    }
}
