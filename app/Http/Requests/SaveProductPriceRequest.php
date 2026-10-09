<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveProductPriceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(['standard', 'locations'])],
            'location_ids' => ['exclude_unless:scope,locations', 'required', 'array', 'min:1'],
            'location_ids.*' => ['integer', 'distinct'],
            'amount' => ['required', 'numeric', 'min:0'],
            'amount_wholesale' => ['required', 'numeric', 'min:0'],
            'starts_date' => ['nullable', 'date_format:Y-m-d', 'required_with:starts_time'],
            'starts_time' => ['nullable', 'date_format:H:i', 'required_with:starts_date'],
            'ends_date' => ['nullable', 'date_format:Y-m-d', 'required_with:ends_time'],
            'ends_time' => ['nullable', 'date_format:H:i', 'required_with:ends_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $product = $this->route('product');
            if (! $product instanceof Product || $this->input('scope') !== 'locations') {
                return;
            }
            $ids = array_map('intval', (array) $this->input('location_ids', []));
            if ($this->route('price') instanceof ProductPrice && count(array_unique($ids)) !== 1) {
                $validator->errors()->add('location_ids', 'Pilih satu lokasi untuk harga ini.');

                return;
            }
            $accessibleIds = $this->user()?->accessibleLocations()->modelKeys() ?? [];
            if (array_diff(array_unique($ids), $accessibleIds) !== []) {
                $validator->errors()->add('location_ids', 'Salah satu lokasi tidak aktif atau tidak ditemukan.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $reason = trim((string) $this->input('reason'));
        $normalized = ['reason' => $reason === '' ? null : $reason];

        if ($this->filled('starts_date') && ! $this->filled('starts_time')) {
            $normalized['starts_time'] = '00:00';
        }
        if ($this->filled('ends_date') && ! $this->filled('ends_time')) {
            $normalized['ends_time'] = '23:59';
        }

        $this->merge($normalized);
    }

    public function attributes(): array
    {
        return [
            'scope' => 'cakupan harga',
            'location_ids' => 'lokasi',
            'location_ids.*' => 'lokasi',
            'amount' => 'harga jual',
            'amount_wholesale' => 'harga grosir',
            'starts_date' => 'tanggal mulai',
            'starts_time' => 'jam mulai',
            'ends_date' => 'tanggal berakhir',
            'ends_time' => 'jam berakhir',
            'reason' => 'alasan perubahan',
        ];
    }

    /** @return array{scope: string, location_ids: list<int>, amount: float, amount_wholesale: float, starts_date: string|null, starts_time: string|null, ends_date: string|null, ends_time: string|null, reason: string|null} */
    public function priceData(): array
    {
        $validated = $this->validated();

        return [
            'scope' => (string) $validated['scope'],
            'location_ids' => array_values(array_map('intval', (array) ($validated['location_ids'] ?? []))),
            'amount' => (float) $validated['amount'],
            'amount_wholesale' => (float) $validated['amount_wholesale'],
            'starts_date' => isset($validated['starts_date']) ? (string) $validated['starts_date'] : null,
            'starts_time' => isset($validated['starts_time']) ? (string) $validated['starts_time'] : null,
            'ends_date' => isset($validated['ends_date']) ? (string) $validated['ends_date'] : null,
            'ends_time' => isset($validated['ends_time']) ? (string) $validated['ends_time'] : null,
            'reason' => isset($validated['reason']) ? (string) $validated['reason'] : null,
        ];
    }
}
