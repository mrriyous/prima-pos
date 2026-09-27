<?php

namespace App\Services\Catalog;

use App\Models\LabelPrintBatch;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LabelPrintingService
{
    public const TEMPLATES = [
        'thermal_40x30' => ['label' => 'Thermal 40 × 30 mm', 'width' => 40.0, 'height' => 30.0, 'page' => 'label'],
        'thermal_50x30' => ['label' => 'Thermal 50 × 30 mm', 'width' => 50.0, 'height' => 30.0, 'page' => 'label'],
        'a4_3x8' => ['label' => 'A4 · 3 × 8 label', 'width' => 63.5, 'height' => 33.9, 'page' => 'a4'],
    ];

    /**
     * @param  array{label_type: string, template: string, options: array<string, bool>, items: array<int, array{product_unit_id: int, quantity: int}>}  $data
     */
    public function create(User $user, array $data): LabelPrintBatch
    {
        return DB::transaction(function () use ($user, $data): LabelPrintBatch {
            $unitIds = collect($data['items'])->pluck('product_unit_id');
            $units = ProductUnit::query()
                ->with(['product', 'barcodes', 'prices'])
                ->whereIn('id', $unitIds)
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->get()
                ->keyBy('id');

            if ($units->count() !== $unitIds->unique()->count()) {
                throw ValidationException::withMessages(['items' => 'Salah satu satuan produk tidak tersedia.']);
            }

            $template = self::TEMPLATES[$data['template']];
            $totalLabels = collect($data['items'])->sum('quantity');
            $batch = LabelPrintBatch::create([
                'business_id' => $user->business_id,
                'location_id' => $user->location_id,
                'created_by' => $user->id,
                'label_type' => $data['label_type'],
                'template' => $data['template'],
                'label_width_mm' => $template['width'],
                'label_height_mm' => $template['height'],
                'options' => $this->options($data['options']),
                'item_count' => count($data['items']),
                'total_labels' => $totalLabels,
                'generated_at' => now(),
            ]);
            $batch->update(['batch_number' => 'LBL-'.now()->format('Ymd').'-'.str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($data['items'] as $item) {
                $unit = $units->get((int) $item['product_unit_id']);
                if (! $unit instanceof ProductUnit) {
                    continue;
                }
                $barcode = $unit->activeBarcode();
                if ($data['label_type'] === LabelPrintBatch::TYPE_PRODUCT_BARCODE && ! $barcode) {
                    throw ValidationException::withMessages([
                        'items' => "Barcode untuk {$unit->product->name} ({$unit->abbreviation}) belum tersedia.",
                    ]);
                }
                $price = $unit->activeRetailPrice();
                if ($price === null) {
                    throw ValidationException::withMessages([
                        'items' => "Harga jual untuk {$unit->product->name} ({$unit->abbreviation}) belum diatur.",
                    ]);
                }
                $batch->items()->create([
                    'product_id' => $unit->product_id,
                    'product_unit_id' => $unit->id,
                    'product_name' => $unit->product->name,
                    'unit_name' => $unit->name,
                    'unit_abbreviation' => $unit->abbreviation,
                    'sku' => $unit->product->sku,
                    'barcode' => $barcode?->barcode,
                    'barcode_symbology' => $barcode ? 'code128' : null,
                    'sale_price' => (float) $price->amount,
                    'quantity' => (int) $item['quantity'],
                ]);
            }

            activity()->performedOn($batch)->causedBy($user)->withProperties([
                'label_type' => $batch->label_type,
                'total_labels' => $batch->total_labels,
            ])->log('Dokumen label dibuat');

            return $batch->load(['items', 'createdBy', 'reprintOf']);
        });
    }

    public function reprint(User $user, LabelPrintBatch $original): LabelPrintBatch
    {
        return DB::transaction(function () use ($user, $original): LabelPrintBatch {
            $original->load('items');
            $batch = LabelPrintBatch::create([
                'business_id' => $user->business_id,
                'location_id' => $user->location_id,
                'created_by' => $user->id,
                'reprint_of_id' => $original->id,
                'label_type' => $original->label_type,
                'template' => $original->template,
                'label_width_mm' => $original->label_width_mm,
                'label_height_mm' => $original->label_height_mm,
                'options' => $original->options,
                'item_count' => $original->item_count,
                'total_labels' => $original->total_labels,
                'generated_at' => now(),
            ]);
            $batch->update(['batch_number' => 'LBL-'.now()->format('Ymd').'-'.str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($original->items as $item) {
                $copy = $item->only([
                    'product_id', 'product_unit_id', 'product_name', 'unit_name', 'unit_abbreviation',
                    'sku', 'barcode', 'barcode_symbology', 'sale_price', 'quantity',
                ]);
                $batch->items()->create($copy);
            }

            activity()->performedOn($batch)->causedBy($user)->withProperties([
                'reprint_of' => $original->batch_number,
                'total_labels' => $batch->total_labels,
            ])->log('Dokumen label dicetak ulang');

            return $batch->load(['items', 'createdBy', 'reprintOf']);
        });
    }

    /** @param array<string, bool> $options
     * @return array<string, bool>
     */
    private function options(array $options): array
    {
        $normalized = collect(['show_name', 'show_price', 'show_unit', 'show_sku', 'show_barcode', 'show_barcode_number'])
            ->mapWithKeys(fn (string $key): array => [$key => (bool) ($options[$key] ?? false)])
            ->all();
        if (! $normalized['show_barcode']) {
            $normalized['show_barcode_number'] = false;
        }

        return $normalized;
    }
}
