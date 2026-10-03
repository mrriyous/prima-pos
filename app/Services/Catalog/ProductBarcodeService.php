<?php

namespace App\Services\Catalog;

use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use Illuminate\Support\Facades\DB;

/**
 * A unit can have many barcodes (old and new packaging, supplier codes). Exactly
 * one of a unit's barcodes is primary: it goes on printed labels and receipts.
 */
class ProductBarcodeService
{
    /** @param array{barcode: string, label?: string|null, is_primary?: bool} $data */
    public function create(ProductUnit $unit, array $data): ProductBarcode
    {
        return DB::transaction(function () use ($unit, $data): ProductBarcode {
            $barcode = $unit->barcodes()->create([
                'business_id' => $unit->product->business_id,
                'product_id' => $unit->product_id,
                'barcode' => $data['barcode'],
                'barcode_type' => 'ean',
                'label' => $data['label'] ?? null,
                'is_primary' => false,
                'is_active' => true,
            ]);
            $this->settlePrimary($unit, ($data['is_primary'] ?? false) ? $barcode : null);

            return $barcode;
        });
    }

    /** @param array{product_unit_id: int, label?: string|null, is_primary?: bool} $data */
    public function update(ProductBarcode $barcode, array $data): ProductBarcode
    {
        return DB::transaction(function () use ($barcode, $data): ProductBarcode {
            $previousUnit = $barcode->unit;
            $moved = $previousUnit->id !== $data['product_unit_id'];
            $barcode->update([
                'product_unit_id' => $data['product_unit_id'],
                'label' => $data['label'] ?? null,
                'is_primary' => $moved ? false : $barcode->is_primary,
            ]);
            $barcode->unsetRelation('unit');

            $this->settlePrimary($barcode->unit, ($data['is_primary'] ?? false) ? $barcode : null);
            if ($moved) {
                $this->settlePrimary($previousUnit);
            }

            return $barcode;
        });
    }

    public function delete(ProductBarcode $barcode): void
    {
        DB::transaction(function () use ($barcode): void {
            $unit = $barcode->unit;
            $barcode->update(['is_primary' => false]);
            $barcode->delete();
            $this->settlePrimary($unit);
        });
    }

    /**
     * Makes $primary the unit's primary barcode, or keeps the current one, or
     * promotes the oldest remaining barcode when the unit has none.
     */
    private function settlePrimary(ProductUnit $unit, ?ProductBarcode $primary = null): void
    {
        $barcodes = $unit->barcodes()->orderBy('id')->get();
        $primary ??= $barcodes->firstWhere('is_primary', true) ?? $barcodes->first();

        $barcodes->each(function (ProductBarcode $barcode) use ($primary): void {
            $isPrimary = $barcode->id === $primary?->id;
            if ($barcode->is_primary !== $isPrimary) {
                $barcode->update(['is_primary' => $isPrimary]);
            }
        });
        $unit->unsetRelation('barcodes');
    }
}
