<?php

namespace App\Services\Import;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Catalog\ProductCategoryService;
use App\Services\Catalog\ProductUnitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductDataImportService
{
    private const HEADERS = [
        'SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN',
        'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER',
        'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS',
    ];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly ProductCatalogService $catalog,
        private readonly ProductCategoryService $categories,
        private readonly ProductUnitService $units,
    ) {}

    /** @return array{total: int, successful: int} */
    public function import(User $user, string $path): array
    {
        $sheets = $this->reader->read($path);
        $errors = [];
        $rows = $this->rows($sheets, $errors);
        $products = [];
        $unitRows = [];
        $skus = [];
        $barcodes = [];
        $unitKeys = [];
        $categoryNames = [];
        $categoryCodes = [];
        $categoryDefinitions = [];

        foreach ($rows as $row) {
            $values = array_pad($row['values'], count(self::HEADERS), null);
            if ($this->blankRow($values)) {
                continue;
            }

            [$sku, $productName, $barcode, $categoryCode, $categoryName, $unitName, $unitAbbreviation, $conversion, $cost, $price, $wholesale, $minimum, $decimal, $active] = $values;
            $sku = Str::upper(trim((string) $sku));
            $categoryCode = Str::upper(trim((string) $categoryCode));
            $categoryName = trim((string) $categoryName);
            $unitAbbreviation = Str::upper(trim((string) $unitAbbreviation));
            $barcode = trim((string) $barcode);
            $prefix = "Baris {$row['row']}";

            if ($sku === '') {
                $errors[] = "{$prefix}: SKU wajib diisi.";
            } elseif (isset($barcodes[$sku]) && $barcodes[$sku] !== $sku) {
                $errors[] = "{$prefix}: SKU {$sku} sama dengan barcode produk lain di file.";
            }
            if (trim((string) $productName) === '') {
                $errors[] = "{$prefix}: NAMA wajib diisi.";
            }
            if (($categoryCode === '') !== ($categoryName === '')) {
                $errors[] = "{$prefix}: KODE KATEGORI dan NAMA KATEGORI harus diisi bersamaan.";
            }
            if (trim((string) $unitName) === '' || $unitAbbreviation === '') {
                $errors[] = "{$prefix}: SATUAN dan SATUAN SINGKAT wajib diisi.";
            }

            $isBase = is_numeric($conversion) && (float) $conversion === 1.0;
            if (! is_numeric($conversion) || (float) $conversion < 1) {
                $errors[] = "{$prefix}: ISI SATUAN harus berupa angka minimal 1.";
            }
            foreach (['HARGA MODAL' => $cost, 'HARGA JUAL ECER' => $price, 'HARGA JUAL GROSIR' => $wholesale, 'STOK MINIMUM' => $minimum] as $label => $number) {
                if (! is_numeric($number) || (float) $number < 0) {
                    $errors[] = "{$prefix}: {$label} harus berupa angka nol atau lebih.";
                }
            }

            $decimalValue = $this->boolean($decimal);
            $activeValue = $this->boolean($active);
            if ($decimalValue === null || $activeValue === null) {
                $errors[] = "{$prefix}: STOK DECIMAL dan STATUS harus berisi Ya atau Tidak.";
            }

            $unitKey = $sku.'|'.$unitAbbreviation;
            if (isset($unitKeys[$unitKey])) {
                $errors[] = "{$prefix}: satuan {$unitAbbreviation} ganda untuk SKU {$sku}.";
            }
            if ($barcode !== '' && isset($barcodes[$barcode])) {
                $errors[] = "{$prefix}: barcode {$barcode} ganda di file.";
            } elseif ($barcode !== '' && isset($skus[$barcode]) && $skus[$barcode] !== $sku) {
                $errors[] = "{$prefix}: barcode {$barcode} sama dengan SKU produk lain di file.";
            }

            $productData = [
                'name' => trim((string) $productName),
                'category_code' => $categoryCode,
                'category_name' => $categoryName,
                'cost_price' => (float) $cost,
                'minimum_stock' => (float) $minimum,
                'is_active' => $activeValue ?? true,
            ];
            if (isset($products[$sku]) && $products[$sku]['attributes'] !== $productData) {
                $errors[] = "{$prefix}: data produk untuk SKU {$sku} harus sama pada setiap baris satuan.";
            }

            if ($categoryCode !== '' && $categoryName !== '') {
                $categorySlug = Str::slug($categoryName);
                if (isset($categoryCodes[$categoryCode]) && $categoryCodes[$categoryCode] !== $categorySlug) {
                    $errors[] = "{$prefix}: Kode Kategori {$categoryCode} memiliki lebih dari satu nama.";
                }
                if (isset($categoryNames[$categorySlug]) && $categoryNames[$categorySlug] !== $categoryCode) {
                    $errors[] = "{$prefix}: Nama Kategori {$categoryName} memiliki lebih dari satu kode.";
                }
                $categoryCodes[$categoryCode] = $categorySlug;
                $categoryNames[$categorySlug] = $categoryCode;
                $categoryDefinitions[$categoryCode] = $categoryName;
            }

            $unitRow = [
                'row' => $row['row'],
                'sku' => $sku,
                'name' => trim((string) $unitName),
                'abbreviation' => $unitAbbreviation,
                'is_base_unit' => $isBase,
                'conversion_quantity' => (float) $conversion,
                'price' => (float) $price,
                'price_wholesale' => (float) $wholesale,
                'allows_decimal_quantity' => $decimalValue ?? false,
                'barcode' => $barcode !== '' ? $barcode : null,
            ];
            $products[$sku] ??= ['attributes' => $productData, 'units' => []];
            $products[$sku]['units'][] = $unitRow;
            $unitRows[] = $unitRow;
            $skus[$sku] = $sku;
            $unitKeys[$unitKey] = true;
            if ($barcode !== '') {
                $barcodes[$barcode] = $sku;
            }
        }

        if ($products === []) {
            $errors[] = 'Sheet Produk harus memiliki minimal satu produk.';
        }
        foreach ($products as $sku => $product) {
            $units = collect($product['units']);
            if ($units->where('is_base_unit', true)->count() !== 1) {
                $errors[] = "SKU {$sku} harus memiliki tepat satu satuan dengan ISI SATUAN 1.";
            }
        }

        $codes = array_values(array_unique([...array_keys($skus), ...array_keys($barcodes)]));
        $this->validateDatabaseValues(array_keys($products), $codes, $categoryCodes, $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 100)]);
        }

        return DB::transaction(function () use ($user, $products, $categoryDefinitions, $unitRows): array {
            $categoryIds = [];
            foreach ($categoryDefinitions as $code => $name) {
                $category = ProductCategory::query()->where('code', $code)->first();
                if ($category === null) {
                    $category = $this->categories->create($user, ['code' => $code, 'name' => $name]);
                } elseif ($category->name !== $name || ! $category->is_active) {
                    $category = $this->categories->update($user, $category, [
                        'code' => $code,
                        'name' => $name,
                        'parent_id' => $category->parent_id,
                        'description' => $category->description,
                    ]);
                }
                $categoryIds[$code] = $category->id;
            }

            foreach ($products as $sku => $productData) {
                $attributes = $productData['attributes'];
                $base = collect($productData['units'])->firstWhere('is_base_unit', true);
                $product = $this->catalog->create([
                    ...$attributes,
                    'sku' => $sku,
                    'product_category_id' => $attributes['category_code'] !== '' ? $categoryIds[$attributes['category_code']] : null,
                    'units' => [[
                        'name' => $base['name'], 'abbreviation' => $base['abbreviation'], 'conversion_quantity' => 1,
                        'price' => $base['price'], 'price_wholesale' => $base['price_wholesale'],
                        'allows_decimal_quantity' => $base['allows_decimal_quantity'], 'barcode' => $base['barcode'],
                        'is_default_sale_unit' => true, 'is_default_purchase_unit' => true,
                    ]],
                ]);
                foreach (collect($productData['units'])->where('is_base_unit', false) as $unit) {
                    $this->units->create($product, $unit);
                }
            }

            return ['total' => count($unitRows), 'successful' => count($unitRows)];
        });
    }

    /**
     * @param  array<string, list<array{row: int, values: list<mixed>}>>  $sheets
     * @param  list<string>  $errors
     * @return list<array{row: int, values: list<mixed>}>
     */
    private function rows(array $sheets, array &$errors): array
    {
        if (! isset($sheets['Produk'])) {
            $errors[] = 'Sheet Produk tidak ditemukan.';

            return [];
        }
        $rows = $sheets['Produk'];
        $actual = array_map(fn ($value) => trim((string) $value), $rows[0]['values'] ?? []);
        if (array_slice($actual, 0, count(self::HEADERS)) !== self::HEADERS) {
            $errors[] = 'Header sheet Produk tidak sesuai template. Unduh dan gunakan template terbaru.';
        }

        return array_slice($rows, 1);
    }

    /**
     * @param  list<string>  $skus
     * @param  list<string>  $codes
     * @param  array<string, string>  $categoryCodes
     * @param  list<string>  $errors
     */
    private function validateDatabaseValues(array $skus, array $codes, array $categoryCodes, array &$errors): void
    {
        foreach (Product::query()->whereIn('sku', $skus)->pluck('name', 'sku') as $sku => $name) {
            $errors[] = "SKU {$sku} sudah dipakai oleh produk {$name}.";
        }
        foreach (ProductBarcode::query()->whereIn('barcode', $codes)->with('product:id,name')->get() as $barcode) {
            $errors[] = "Kode {$barcode->barcode} sudah dipakai sebagai barcode produk {$barcode->product->name}.";
        }
        foreach (Product::query()->whereIn('sku', $codes)->whereNotIn('sku', $skus)->get(['sku', 'name']) as $product) {
            $errors[] = "Kode {$product->sku} sudah dipakai sebagai SKU produk {$product->name}.";
        }

        $importedCodes = array_keys($categoryCodes);
        foreach (ProductCategory::query()->whereIn('slug', array_values($categoryCodes))->whereNotIn('code', $importedCodes)->get(['name', 'code']) as $category) {
            $errors[] = "Nama kategori {$category->name} sudah dipakai dengan kode {$category->code}.";
        }
    }

    /** @param list<mixed> $values */
    private function blankRow(array $values): bool
    {
        return collect($values)->every(fn ($value) => trim((string) $value) === '');
    }

    private function boolean(mixed $value): ?bool
    {
        return match (Str::lower(trim((string) $value))) {
            'ya', 'yes', 'true', '1', 'aktif' => true,
            'tidak', 'no', 'false', '0', 'nonaktif' => false,
            default => null,
        };
    }
}
