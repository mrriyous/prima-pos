<?php

namespace Tests\Concerns;

use App\Models\Product;
use App\Services\Catalog\ProductBarcodeService;
use App\Services\Catalog\ProductUnitService;
use Illuminate\Support\Arr;

trait CreatesProducts
{
    /**
     * A product with one base unit named after `unit`, priced at `selling_price`,
     * with an optional `barcode` and an opening `stock_quantity`.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function seedProduct(array $attributes): Product
    {
        $unit = (string) ($attributes['unit'] ?? 'pcs');
        $product = Product::create([...Arr::except($attributes, ['barcode', 'selling_price']), 'unit' => $unit]);
        $base = app(ProductUnitService::class)->createBase($product, [
            'name' => $unit, 'abbreviation' => $unit, 'price' => $attributes['selling_price'] ?? 0,
        ]);
        if (filled($attributes['barcode'] ?? null)) {
            app(ProductBarcodeService::class)->create($base, ['barcode' => (string) $attributes['barcode']]);
        }

        return $product;
    }
}
