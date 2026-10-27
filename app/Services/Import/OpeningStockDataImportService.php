<?php

namespace App\Services\Import;

use App\Models\DataImport;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Catalog\ProductUnitService;
use App\Services\Inventory\StockReceivingService;
use App\Services\TimezoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OpeningStockDataImportService
{
    private const HEADERS = [
        'SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN',
        'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN',
    ];

    public function __construct(
        private readonly SpreadsheetReader $reader,
        private readonly ProductCatalogService $catalog,
        private readonly ProductUnitService $units,
        private readonly StockReceivingService $receivings,
        private readonly TimezoneService $timezones,
    ) {}

    /** @return array{total: int, successful: int, reference: string} */
    public function import(DataImport $import, User $user, string $path): array
    {
        $location = $import->location;
        if ($location === null) {
            throw ValidationException::withMessages(['file' => 'Lokasi import stok awal tidak tersedia.']);
        }

        $sheets = $this->reader->read($path);
        $rows = $sheets['Stok Awal'] ?? [];
        $errors = [];
        $actual = array_map(fn ($value) => trim((string) $value), $rows[0]['values'] ?? []);
        if (array_slice($actual, 0, count(self::HEADERS)) !== self::HEADERS) {
            $errors[] = 'Header sheet Stok Awal tidak sesuai template. Unduh dan gunakan template terbaru.';
        }

        $inputRows = [];
        $skus = [];
        $barcodes = [];
        $productNames = [];
        $productUnits = [];
        foreach (array_slice($rows, 1) as $row) {
            $values = array_pad($row['values'], count(self::HEADERS), null);
            if (collect($values)->every(fn ($value) => trim((string) $value) === '')) {
                continue;
            }

            [$sku, $name, $barcode, $unit, $quantity, $contents, $unitCost, $retailPrice, $wholesalePrice] = $values;
            $sku = Str::upper(trim((string) $sku));
            $barcode = trim((string) $barcode);
            $unit = Str::upper(trim((string) $unit));
            $name = trim((string) $name);
            $prefix = "Baris {$row['row']}";

            if ($sku === '') {
                $errors[] = "{$prefix}: SKU wajib diisi.";
            } elseif (isset($barcodes[$sku]) && $barcodes[$sku] !== $sku) {
                $errors[] = "{$prefix}: SKU {$sku} sama dengan barcode produk lain di file.";
            }
            if ($name === '') {
                $errors[] = "{$prefix}: NAMA wajib diisi.";
            } elseif ($sku !== '' && isset($productNames[$sku]) && $productNames[$sku] !== $name) {
                $errors[] = "{$prefix}: NAMA untuk SKU {$sku} harus sama dengan baris sebelumnya.";
            }
            if ($unit === '') {
                $errors[] = "{$prefix}: SATUAN wajib diisi.";
            }
            if (! is_numeric($quantity) || (float) $quantity < 0) {
                $errors[] = "{$prefix}: QTY harus berupa angka nol atau lebih.";
            }
            if (! is_numeric($contents) || (float) $contents < 1) {
                $errors[] = "{$prefix}: ISI/SATUAN harus berupa angka minimal 1.";
            }
            if (in_array($unit, ['PC', 'PCS', 'PIECE'], true) && is_numeric($contents) && (float) $contents !== 1.0) {
                $errors[] = "{$prefix}: SATUAN {$unit} harus memiliki ISI/SATUAN 1.";
            }
            foreach (['MODAL/SATUAN' => $unitCost, 'JUAL ECER/SATUAN' => $retailPrice, 'JUAL GROSIR/SATUAN' => $wholesalePrice] as $label => $amount) {
                if (! is_numeric($amount) || (float) $amount < 0) {
                    $errors[] = "{$prefix}: {$label} harus berupa angka nol atau lebih.";
                }
            }

            if ($barcode !== '' && isset($barcodes[$barcode])) {
                $errors[] = "{$prefix}: barcode {$barcode} ganda di file.";
            } elseif ($barcode !== '' && isset($skus[$barcode]) && $skus[$barcode] !== $sku) {
                $errors[] = "{$prefix}: barcode {$barcode} sama dengan SKU produk lain di file.";
            }

            if ($sku !== '' && $name !== '') {
                $productNames[$sku] ??= $name;
            }
            if ($sku !== '' && $unit !== '') {
                [$unitName, $unitAbbreviation] = $this->unitDefinition($unit);
                $unitKey = $sku.'|'.$unitAbbreviation;
                if (isset($productUnits[$unitKey])) {
                    $errors[] = "{$prefix}: satuan {$unitAbbreviation} ganda untuk SKU {$sku}.";
                }
                $productUnits[$unitKey] = true;
            } else {
                [$unitName, $unitAbbreviation] = ['', ''];
            }

            $skus[$sku] = $sku;
            if ($barcode !== '') {
                $barcodes[$barcode] = $sku;
            }
            $inputRows[] = [
                'sku' => $sku,
                'name' => $name,
                'barcode' => $barcode !== '' ? $barcode : null,
                'quantity' => (float) $quantity,
                'unit_name' => $unitName,
                'unit_abbreviation' => $unitAbbreviation,
                'unit_cost' => (float) $unitCost,
                'contents' => (float) $contents,
                'retail_price' => (float) $retailPrice,
                'wholesale_price' => (float) $wholesalePrice,
            ];
        }
        if ($inputRows === []) {
            $errors[] = 'Sheet Stok Awal harus memiliki minimal satu produk.';
        } elseif (! collect($inputRows)->contains(fn (array $row): bool => $row['quantity'] > 0)) {
            $errors[] = 'Sheet Stok Awal harus memiliki minimal satu baris dengan QTY lebih dari nol.';
        }

        $products = collect($inputRows)->groupBy('sku');
        foreach ($products as $sku => $productRows) {
            if ($productRows->where('contents', 1.0)->count() > 1) {
                $errors[] = "SKU {$sku} hanya boleh memiliki satu satuan dengan ISI/SATUAN 1.";
            }
        }

        foreach (Product::query()->whereIn('sku', array_keys($skus))->pluck('name', 'sku') as $sku => $name) {
            $errors[] = "SKU {$sku} sudah dipakai oleh produk {$name}.";
        }
        $codes = array_values(array_unique([...array_keys($skus), ...array_keys($barcodes)]));
        foreach (ProductBarcode::query()->whereIn('barcode', $codes)->with('product:id,name')->get() as $existingBarcode) {
            $errors[] = "Kode {$existingBarcode->barcode} sudah dipakai sebagai barcode produk {$existingBarcode->product->name}.";
        }
        foreach (Product::query()->whereIn('sku', array_keys($barcodes))->whereNotIn('sku', array_keys($skus))->get(['sku', 'name']) as $product) {
            $errors[] = "Kode {$product->sku} sudah dipakai sebagai SKU produk {$product->name}.";
        }

        $inventoryLocation = InventoryLocation::withoutGlobalScopes()
            ->where('business_id', $import->business_id)
            ->where('location_id', $location->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();
        if ($inventoryLocation === null) {
            $errors[] = "Lokasi {$location->name} tidak memiliki lokasi inventory aktif.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 100)]);
        }

        return DB::transaction(function () use ($user, $inputRows, $products, $import, $location): array {
            $stockLines = [];
            foreach ($products as $productRows) {
                $rows = $productRows->sortBy([
                    ['contents', 'asc'],
                    ['unit_abbreviation', 'asc'],
                ])->values();
                $baseRow = $rows->firstWhere('contents', 1.0);
                $priceSource = $baseRow ?? $rows->first();
                $product = $this->catalog->create([
                    'name' => $priceSource['name'],
                    'sku' => $priceSource['sku'],
                    'cost_price' => round($priceSource['unit_cost'] / $priceSource['contents'], 2),
                    'product_category_id' => null,
                    'minimum_stock' => 0,
                    'is_active' => true,
                    'units' => [[
                        'name' => $baseRow['unit_name'] ?? 'Piece', 'abbreviation' => $baseRow['unit_abbreviation'] ?? 'PC', 'conversion_quantity' => 1,
                        'price' => round($priceSource['retail_price'] / $priceSource['contents'], 2),
                        'price_wholesale' => round($priceSource['wholesale_price'] / $priceSource['contents'], 2),
                        'allows_decimal_quantity' => false, 'barcode' => $baseRow['barcode'] ?? null,
                        'is_default_sale_unit' => true, 'is_default_purchase_unit' => true,
                    ]],
                ]);

                $baseUnit = $product->units->firstWhere('is_base_unit', true);
                if (! $baseUnit instanceof ProductUnit) {
                    throw new \RuntimeException("Satuan dasar {$product->name} gagal dibuat.");
                }

                $purchaseRow = $rows->sortByDesc('contents')->first();
                foreach ($rows as $row) {
                    $stockUnit = $baseRow !== null && $row === $baseRow
                        ? $baseUnit
                        : $this->units->create($product, [
                            'name' => $row['unit_name'],
                            'abbreviation' => $row['unit_abbreviation'],
                            'conversion_quantity' => $row['contents'],
                            'price' => $row['retail_price'],
                            'price_wholesale' => $row['wholesale_price'],
                            'is_default_purchase_unit' => $row === $purchaseRow,
                            'allows_decimal_quantity' => false,
                            'barcode' => $row['barcode'],
                        ]);
                    if ($row['quantity'] > 0) {
                        $stockLines[] = [
                            'product_id' => $product->id,
                            'unit_id' => $stockUnit->id,
                            'quantity' => $row['quantity'],
                            'unit_cost' => $row['unit_cost'],
                        ];
                    }
                }
            }

            $date = $this->timezones->convertToLocalTime(now(), $this->timezones->getLocationTimeoffset($location), 'Y-m-d');
            $receiving = $this->receivings->createDraft($user, [
                'received_at' => $date,
                'reason' => StockReceiving::REASON_OPENING_STOCK,
                'notes' => 'Import stok awal dari '.$import->original_filename,
                'items' => $stockLines,
            ]);
            $receiving = $this->receivings->complete($user, $receiving);

            return ['total' => count($inputRows), 'successful' => count($inputRows), 'reference' => $receiving->number];
        });
    }

    /** @return array{string, string} */
    private function unitDefinition(string $unit): array
    {
        return match (Str::lower($unit)) {
            'pc', 'pcs', 'piece' => ['Piece', 'PC'],
            'dus' => ['Dus', 'DUS'],
            'ktk', 'kotak' => ['Kotak', 'KTK'],
            'bal' => ['Bal', 'BAL'],
            'ikat', 'ikt' => ['Ikat', 'IKT'],
            'renteng', 'rtg' => ['Renteng', 'RTG'],
            default => [Str::ucfirst(Str::lower($unit)), Str::upper($unit)],
        };
    }
}
