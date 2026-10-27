<?php

namespace App\Http\Requests\StockReceiving;

use App\Facades\Timezone;
use App\Models\StockReceiving;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStockReceivingRequest extends FormRequest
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
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'delivery_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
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

    /**
     * The receiving date is a local calendar day; it is stored as the start of that day in UTC.
     *
     * @return array{received_at: string, reason: string, notes: string|null, items: list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost?: float|int|string|null, notes?: string|null}>}
     */
    public function receivingData(): array
    {
        /** @var list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost?: float|int|string|null, notes?: string|null}> $items */
        $items = array_values($this->validated('items'));

        return [
            'received_at' => Timezone::localDayToUtcRange((string) $this->validated('received_at'))[0]->toDateTimeString(),
            'reason' => (string) $this->validated('reason'),
            'supplier_name' => $this->validated('supplier_name'),
            'notes' => $this->validated('notes'),
            ...($this->exists('delivery_cost') ? ['delivery_cost' => $this->validated('delivery_cost') ?? 0] : []),
            'items' => $items,
        ];
    }
}
