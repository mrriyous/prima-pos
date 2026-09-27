<?php

namespace App\Http\Requests;

use App\Support\Access;
use App\Support\LocationOpeningHours;
use App\Support\StoreTimezone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_BRANCHES) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => Str::upper(trim((string) $this->input('code'))),
            'address' => $this->nullableTrimmed('address'),
            'city' => $this->nullableTrimmed('city'),
            'zip_code' => $this->nullableTrimmed('zip_code'),
            'country' => $this->nullableTrimmed('country'),
            'phone' => $this->nullableTrimmed('phone'),
            'email' => $this->nullableTrimmed('email'),
        ]);
        $rawTimezone = $this->input('timezone');
        $matchedTimezone = StoreTimezone::matchClient(is_string($rawTimezone) ? $rawTimezone : null);
        if ($matchedTimezone !== null) {
            $this->merge(['timezone' => $matchedTimezone]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = $this->user()?->business_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required', 'string', 'min:2', 'max:30', 'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('locations', 'code')->where(fn ($query) => $query
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at')),
            ],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:100', Rule::in($this->countryNames())],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'string', Rule::in(StoreTimezone::identifiers())],
            'opening_hours' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->exists('opening_hours') || $this->input('opening_hours') === null) {
                return;
            }
            $message = LocationOpeningHours::message($this->input('opening_hours'));
            if ($message !== null) {
                $validator->errors()->add('opening_hours', $message);
            }
        });
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama lokasi',
            'code' => 'kode lokasi',
            'address' => 'alamat',
            'city' => 'kota',
            'zip_code' => 'kode pos',
            'country' => 'negara',
            'phone' => 'telepon',
            'email' => 'email',
            'timezone' => 'zona waktu',
            'opening_hours' => 'jam operasional',
            'is_active' => 'status aktif',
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

    private function nullableTrimmed(string $key): ?string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? null : $value;
    }
}
