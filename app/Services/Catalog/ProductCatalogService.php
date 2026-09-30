<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCatalogService
{
    /** @param array{name: string, sku: string, cost_price: int|float|string, product_category_id?: int|null, minimum_stock: int|float|string, is_active: bool, units: array<int, array{id?: int, name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, barcode?: string|null, is_base_unit: bool, is_default_sale_unit: bool, is_default_purchase_unit: bool}>} $data */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $baseIndex = $this->validateDefaults($data);
            $base = $data['units'][$baseIndex];
            $product = Product::create([
                'product_category_id' => $data['product_category_id'] ?? null,
                'name' => $data['name'], 'sku' => $data['sku'],
                'barcode' => ($base['barcode'] ?? null) ?: null, 'unit' => $base['abbreviation'],
                'cost_price' => $data['cost_price'], 'selling_price' => $base['price'], 'stock_quantity' => 0,
                'minimum_stock' => $data['minimum_stock'], 'is_active' => $data['is_active'],
            ]);

            $generated = $product->units()->with(['barcodes', 'prices'])->firstOrFail();
            $this->syncUnit($product, $generated, $base);
            foreach ($data['units'] as $index => $unitData) {
                if ($index === $baseIndex) {
                    continue;
                }
                $this->syncUnit($product, new ProductUnit, $unitData);
            }

            return $product->load(['category', 'units.barcodes', 'units.prices']);
        });
    }

    /** @param array{name: string, sku: string, cost_price: int|float|string, product_category_id?: int|null, minimum_stock: int|float|string, is_active: bool, units: array<int, array{id?: int, name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, barcode?: string|null, is_base_unit: bool, is_default_sale_unit: bool, is_default_purchase_unit: bool}>} $data */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $baseIndex = $this->validateDefaults($data);
            $base = $data['units'][$baseIndex];
            $product->update([
                'product_category_id' => $data['product_category_id'] ?? null, 'name' => $data['name'],
                'sku' => $data['sku'], 'barcode' => ($base['barcode'] ?? null) ?: null,
                'unit' => $base['abbreviation'], 'cost_price' => $data['cost_price'], 'selling_price' => $base['price'],
                'minimum_stock' => $data['minimum_stock'], 'is_active' => $data['is_active'],
            ]);

            // Release every old unique value first so two units can swap barcodes.
            $product->barcodes()->withTrashed()->forceDelete();
            $kept = [];
            foreach ($data['units'] as $unitData) {
                $unit = isset($unitData['id'])
                    ? $product->units()->withTrashed()->findOrFail((int) $unitData['id'])
                    : new ProductUnit;
                $this->syncUnit($product, $unit, $unitData);
                $kept[] = $unit->id;
            }
            $product->units()->whereNotIn('id', $kept)->get()->each(fn (ProductUnit $unit) => $this->deleteUnit($unit));

            return $product->load(['category', 'units.barcodes', 'units.prices']);
        });
    }

    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $product->units()->get()->each(fn (ProductUnit $unit) => $this->deleteUnit($unit));
            $product->delete();
        });
    }

    /**
     * @param  list<int>  $productIds
     * @return int Jumlah produk yang statusnya berubah.
     */
    public function setActive(array $productIds, bool $active): int
    {
        return DB::transaction(function () use ($productIds, $active): int {
            $products = Product::query()
                ->whereKey($productIds)
                ->where('is_active', ! $active)
                ->lockForUpdate()
                ->get();
            $products->each(fn (Product $product) => $product->update(['is_active' => $active]));

            return $products->count();
        });
    }

    /**
     * @param  list<int>  $productIds
     * @return int Jumlah produk yang dihapus.
     */
    public function deleteMany(array $productIds): int
    {
        return DB::transaction(function () use ($productIds): int {
            $products = Product::query()->whereKey($productIds)->lockForUpdate()->get();
            $products->each(fn (Product $product) => $this->delete($product));

            return $products->count();
        });
    }

    /** @param array{id?: int, name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, barcode?: string|null, is_base_unit: bool, is_default_sale_unit: bool, is_default_purchase_unit: bool} $data */
    private function syncUnit(Product $product, ProductUnit $unit, array $data): void
    {
        if ($unit->exists && $unit->trashed()) {
            $unit->restore();
        }
        $unit->fill([
            'product_id' => $product->id, 'name' => $data['name'],
            'abbreviation' => $data['abbreviation'], 'conversion_quantity' => $data['conversion_quantity'],
            'is_base_unit' => $data['is_base_unit'], 'is_default_sale_unit' => $data['is_default_sale_unit'],
            'is_default_purchase_unit' => $data['is_default_purchase_unit'], 'is_active' => true,
        ])->save();

        // Sale items keep their own barcode snapshot, so stale configuration can be
        // physically replaced to release the database-level unique barcode value.
        $unit->barcodes()->withTrashed()->forceDelete();
        if (! empty($data['barcode'])) {
            $unit->barcodes()->create([
                'product_id' => $product->id, 'barcode' => $data['barcode'],
                'barcode_type' => 'ean', 'is_primary' => true, 'is_active' => true,
            ]);
        }
        $unit->prices()->get()->each->delete();
        $unit->prices()->create(['price_type' => 'retail', 'amount' => $data['price'], 'is_active' => true]);
    }

    private function deleteUnit(ProductUnit $unit): void
    {
        $unit->barcodes()->withTrashed()->forceDelete();
        $unit->prices()->get()->each->delete();
        $unit->delete();
    }

    /**
     * @param  array{name: string, sku: string, cost_price: int|float|string, product_category_id?: int|null, minimum_stock: int|float|string, is_active: bool, units: array<int, array{id?: int, name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, barcode?: string|null, is_base_unit: bool, is_default_sale_unit: bool, is_default_purchase_unit: bool}>}  $data
     * @return int Index satuan dasar.
     */
    private function validateDefaults(array $data): int
    {
        $baseIndexes = [];
        $saleCount = 0;
        $purchaseCount = 0;
        foreach ($data['units'] as $index => $unit) {
            if ($unit['is_base_unit']) {
                $baseIndexes[] = $index;
            }
            $saleCount += $unit['is_default_sale_unit'] ? 1 : 0;
            $purchaseCount += $unit['is_default_purchase_unit'] ? 1 : 0;
        }
        if (count($baseIndexes) !== 1 || $saleCount !== 1 || $purchaseCount !== 1) {
            throw ValidationException::withMessages(['units' => 'Pilih tepat satu satuan dasar, satuan jual utama, dan satuan beli utama.']);
        }

        return $baseIndexes[0];
    }
}
