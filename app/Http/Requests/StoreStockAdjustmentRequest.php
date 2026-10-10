<?php

namespace App\Http\Requests;

use App\Facades\Timezone;
use App\Models\StockAdjustment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');

        return [
            'adjusted_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'location_id' => ['required', 'integer', Rule::in($this->user()->postableLocations()->modelKeys())],
            'reason' => ['required', Rule::in(StockAdjustment::reasons())],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.new_quantity' => ['required', 'numeric', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'adjusted_at' => 'tanggal penyesuaian',
            'location_id' => 'lokasi',
            'reason' => 'alasan',
            'notes' => 'catatan',
            'items' => 'produk',
            'items.*.product_unit_id' => 'satuan',
            'items.*.new_quantity' => 'stok seharusnya',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['adjusted_at.before_or_equal' => 'Tanggal penyesuaian tidak boleh melewati hari ini.'];
    }

    /**
     * The adjustment date is a local calendar day; it is stored as the start of that day in UTC.
     *
     * @return array{adjusted_at: string, location_id: int, reason: string, notes: string|null, items: list<array{product_id: int, product_unit_id: int, new_quantity: float|int|string}>}
     */
    public function adjustmentData(): array
    {
        /** @var list<array{product_id: int, product_unit_id: int, new_quantity: float|int|string}> $items */
        $items = array_values($this->validated('items'));

        return [
            'adjusted_at' => Timezone::localDayToUtcRange((string) $this->validated('adjusted_at'))[0]->toDateTimeString(),
            'location_id' => (int) $this->validated('location_id'),
            'reason' => (string) $this->validated('reason'),
            'notes' => $this->validated('notes'),
            'items' => $items,
        ];
    }
}
