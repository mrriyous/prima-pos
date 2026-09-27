<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\StoreTimezone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    protected function prepareForValidation(): void
    {
        $timezone = $this->input('timezone');
        $matchedTimezone = StoreTimezone::matchClient(is_string($timezone) ? $timezone : null);

        $this->merge([
            'business_name' => trim((string) $this->input('business_name')),
            'location_name' => trim((string) $this->input('location_name')),
            'location_code' => Str::upper(trim((string) $this->input('location_code'))),
            'address' => trim((string) $this->input('address')),
            'city' => trim((string) $this->input('city')),
            'zip_code' => trim((string) $this->input('zip_code')),
            'country' => trim((string) $this->input('country')),
            'timezone' => $matchedTimezone ?? $timezone,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'location_name' => ['required', 'string', 'max:255'],
            'location_code' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[A-Z0-9._-]+$/'],
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:100'],
            'zip_code' => ['required', 'string', 'max:20'],
            'country' => ['required', 'string', Rule::in($this->countryNames())],
            'timezone' => ['required', 'string', Rule::in(StoreTimezone::identifiers())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'location_code.regex' => 'Kode lokasi hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.',
            'country.in' => 'Pilih negara yang tersedia.',
            'timezone.in' => 'Pilih WIB, WITA, atau WIT.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'business_name' => 'nama bisnis',
            'location_name' => 'nama lokasi',
            'location_code' => 'kode lokasi',
            'address' => 'alamat',
            'city' => 'kota atau kabupaten',
            'zip_code' => 'kode pos',
            'country' => 'negara',
            'timezone' => 'zona waktu',
        ];
    }

    /** @return list<string> */
    private function countryNames(): array
    {
        return collect(config('countries', []))
            ->pluck('name')
            ->filter(fn (mixed $name): bool => is_string($name) && $name !== '')
            ->values()
            ->all();
    }
}
