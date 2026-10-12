<?php

namespace App\Http\Requests;

use App\Models\DataImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDataImportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([DataImport::TYPE_PRODUCTS, DataImport::TYPE_OPENING_STOCK])],
            'location_id' => ['nullable', 'integer'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('type') !== DataImport::TYPE_OPENING_STOCK) {
                return;
            }
            $locationId = (int) $this->input('location_id');
            if ($locationId <= 0) {
                $validator->errors()->add('location_id', 'Pilih lokasi untuk import stok awal.');

                return;
            }
            if (! $this->user()?->accessibleLocations()->contains('id', $locationId)) {
                $validator->errors()->add('location_id', 'Lokasi tidak tersedia untuk akun ini.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['type' => 'jenis import', 'location_id' => 'lokasi', 'file' => 'file Excel'];
    }
}
