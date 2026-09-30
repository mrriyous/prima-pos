<?php

namespace App\Http\Requests;

use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProductCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_CATALOG) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => Str::upper(trim((string) $this->input('code'))),
            'parent_id' => filled($this->input('parent_id')) ? (int) $this->input('parent_id') : null,
            'description' => filled($this->input('description'))
                ? trim((string) $this->input('description'))
                : null,
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $businessId = $this->user()?->business_id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'min:2', 'max:20', 'regex:/^[A-Z0-9._-]+$/'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('product_categories', 'id')->where(fn ($query) => $query
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at')),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array{name: string, code: string, parent_id?: int|null, description?: string|null} */
    public function categoryData(): array
    {
        /** @var array{name: string, code: string, parent_id?: int|null, description?: string|null} */
        return $this->validated();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama kategori',
            'code' => 'kode kategori',
            'parent_id' => 'kategori induk',
            'description' => 'deskripsi',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'code.required' => 'Kode kategori wajib diisi.',
            'code.regex' => 'Kode kategori hanya boleh huruf, angka, titik, strip, atau garis bawah.',
            'parent_id.exists' => 'Kategori induk tidak valid.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
        ];
    }
}
