<?php

namespace App\Http\Requests\StockReceiving;

use App\Models\StockReceiving;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStockReceivingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::CREATE_STOCK_RECEIVING) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'received_at' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', Rule::in(StockReceiving::reasons())],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'complete' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'received_at' => 'tanggal penerimaan',
            'reason' => 'alasan penerimaan',
            'notes' => 'catatan',
            'items' => 'produk',
            'items.*.product_id' => 'produk',
            'items.*.unit_id' => 'satuan',
            'items.*.quantity' => 'jumlah diterima',
            'items.*.unit_cost' => 'harga modal',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu produk.',
            'items.min' => 'Tambahkan minimal satu produk.',
            'items.*.quantity.gt' => 'Jumlah diterima harus lebih dari 0.',
        ];
    }
}
