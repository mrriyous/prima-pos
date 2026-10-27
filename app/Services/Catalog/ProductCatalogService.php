<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductCatalogService
{
    public function __construct(
        private readonly ProductImageService $images,
        private readonly ProductUnitService $units,
        private readonly ProductBarcodeService $barcodes,
    ) {}

    /** @param array{name: string, sku: string, cost_price: int|float|string, product_category_id?: int|null, minimum_stock: int|float|string, is_active: bool, image?: UploadedFile|null, image_crop?: array{left: float, top: float, width: float, height: float}|null, units: list<array{name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, price_wholesale: int|float|string, is_default_sale_unit: bool, is_default_purchase_unit: bool, allows_decimal_quantity: bool, barcode?: string|null}>} $data */
    public function create(array $data): Product
    {
        $imageKey = null;
        $businessId = null;

        try {
            return DB::transaction(function () use ($data, &$imageKey, &$businessId): Product {
                $baseData = $data['units'][0];
                $product = Product::create([
                    'product_category_id' => $data['product_category_id'] ?? null,
                    'name' => $data['name'], 'sku' => $data['sku'], 'unit' => $baseData['abbreviation'],
                    'cost_price' => $data['cost_price'], 'stock_quantity' => 0,
                    'minimum_stock' => $data['minimum_stock'], 'is_active' => $data['is_active'],
                ]);
                $businessId = (int) $product->business_id;

                if (($data['image'] ?? null) !== null && ($data['image_crop'] ?? null) !== null) {
                    $imageKey = $this->images->store($product, $data['image'], $data['image_crop']);
                    $product->update(['image_key' => $imageKey]);
                }

                $base = $this->units->createBase($product, [
                    'name' => $baseData['name'], 'abbreviation' => $baseData['abbreviation'],
                    'price' => $baseData['price'], 'price_wholesale' => $baseData['price_wholesale'],
                    'allows_decimal_quantity' => $baseData['allows_decimal_quantity'],
                ]);
                if (filled($baseData['barcode'] ?? null)) {
                    $this->barcodes->create($base, ['barcode' => (string) $baseData['barcode']]);
                }

                foreach (array_slice($data['units'], 1) as $unitData) {
                    $this->units->create($product, $unitData);
                }

                return $product->load(['category', 'units.barcodes', 'units.resolvablePrices']);
            });
        } catch (Throwable $exception) {
            if ($imageKey !== null && $businessId !== null) {
                $this->images->deleteByKey($businessId, $imageKey);
            }

            throw $exception;
        }
    }

    /** @param array{name: string, sku: string, cost_price: int|float|string, product_category_id?: int|null, minimum_stock: int|float|string, is_active: bool, image?: UploadedFile|null, image_crop?: array{left: float, top: float, width: float, height: float}|null, remove_image?: bool} $data */
    public function update(Product $product, array $data): Product
    {
        $previousKey = $product->image_key;
        $newKey = ($data['image'] ?? null) !== null && ($data['image_crop'] ?? null) !== null
            ? $this->images->store($product, $data['image'], $data['image_crop'])
            : null;

        try {
            $attributes = [
                'product_category_id' => $data['product_category_id'] ?? null, 'name' => $data['name'],
                'sku' => $data['sku'], 'cost_price' => $data['cost_price'],
                'minimum_stock' => $data['minimum_stock'], 'is_active' => $data['is_active'],
            ];
            if ($newKey !== null || ($data['remove_image'] ?? false)) {
                $attributes['image_key'] = $newKey;
            }
            $product->update($attributes);
        } catch (Throwable $exception) {
            if ($newKey !== null) {
                $this->images->delete($product, $newKey);
            }

            throw $exception;
        }

        if (($newKey !== null || ($data['remove_image'] ?? false)) && $previousKey !== null) {
            $this->images->delete($product, $previousKey);
        }

        return $product;
    }

    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $product->units()->get()->each(fn (ProductUnit $unit) => $this->units->remove($unit));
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
}
