<?php

namespace App\Http\Requests;

use App\Models\InventoryBalance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InventoryIndexRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'regex:/^(none|[0-9]+)$/'],
            'status' => ['nullable', Rule::in(array_keys(InventoryBalance::STATUSES))],
            'sort' => ['nullable', Rule::in(InventoryBalance::SORTS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', Rule::in(InventoryBalance::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array{search: string|null, category: string|null, status: string, sort: string, direction: string} */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'category' => $this->validated('category'),
            'status' => $this->validated('status') ?? 'all',
            'sort' => $this->validated('sort') ?? 'product',
            'direction' => $this->validated('direction') ?? 'asc',
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? InventoryBalance::PER_PAGE_OPTIONS[0]);
    }
}
