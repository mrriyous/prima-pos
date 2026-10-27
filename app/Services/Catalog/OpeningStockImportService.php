<?php

namespace App\Services\Catalog;

use App\Data\OpeningStockRow;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\User;
use App\Services\Inventory\StockReceivingService;
use App\Services\TimezoneService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Imports an opening stock sheet. For every row:
 *   1. The product gets a Piece (PC) unit, sold at Jual Eceran/Pcs and Jual Grosir/Pcs.
 *   2. When Isi/Dus is more than 1, it also gets the purchase unit (Kotak, Bal, …)
 *      holding that many pieces, sold at Jual Grosir/Dus.
 *   3. Qty Beli of the purchase unit is added as opening stock at Modal/Dus.
 *
 * All stock goes into one completed Stock Receiving with reason Stok awal.
 *
 * @phpstan-type ImportResult array{row: int, name: string, status: string, sku: string|null, stock: string|null, note: string|null}
 */
class OpeningStockImportService
{
    public const STATUS_CREATED = 'Dibuat';

    public const STATUS_STOCK_ADDED = 'Tambah stok';

    public const STATUS_SKIPPED = 'Dilewati';

    public function __construct(
        private readonly ProductCatalogService $catalog,
        private readonly ProductUnitService $units,
        private readonly StockReceivingService $receivings,
        private readonly TimezoneService $timezones,
    ) {}

    /** @return list<OpeningStockRow> */
    public function rows(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        try {
            $firstSheet = $reader->getSheetIterator()->current();
            foreach ($firstSheet->getRowIterator() as $number => $sheetRow) {
                if ($number === 1) {
                    continue;
                }

                $values = array_map(fn (int $column) => $this->cellValue($sheetRow->cells[$column] ?? null), range(0, 9));
                $row = OpeningStockRow::fromSheet($number, $values);
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /**
     * Running the same sheet twice is safe: a product that already has a completed
     * Stok awal is skipped, so a second run only picks up rows fixed since the first.
     *
     * @param  list<OpeningStockRow>  $rows
     * @return array{results: list<ImportResult>, receiving: StockReceiving|null}
     */
    public function import(User $admin, array $rows, string $source): array
    {
        return DB::transaction(function () use ($admin, $rows, $source): array {
            $location = app(TenantContext::class)->location();
            $skuPrefix = rtrim((string) $location?->code, '-').'-';
            $lastSku = $this->lastSkuNumber($skuPrefix);
            $results = [];
            $stockLines = [];
            $namesSeen = [];

            foreach ($rows as $row) {
                $name = Str::lower($row->name);
                $skipReason = $row->error ?? (isset($namesSeen[$name]) ? 'Nama produk ganda di file' : null);
                $namesSeen[$name] = true;
                if ($skipReason !== null) {
                    $results[] = $this->result($row, self::STATUS_SKIPPED, null, $skipReason);

                    continue;
                }

                $product = Product::query()->whereRaw('LOWER(name) = ?', [$name])->first();
                if ($product !== null && $this->hasOpeningStock($product)) {
                    $results[] = $this->result($row, self::STATUS_SKIPPED, $product, 'Stok awal sudah tercatat');

                    continue;
                }

                $status = self::STATUS_STOCK_ADDED;
                if ($product === null) {
                    $product = $this->createProduct($row, $this->nextSku($skuPrefix, $lastSku));
                    $status = self::STATUS_CREATED;
                }

                $purchaseUnit = $this->purchaseUnit($product, $row);
                if ($purchaseUnit === null) {
                    $results[] = $this->result($row, self::STATUS_SKIPPED, $product, 'Produk sudah ada tanpa satuan isi '.$this->quantity($row->piecesPerPack));

                    continue;
                }

                $stockLines[] = [
                    'product_id' => $product->id,
                    'unit_id' => $purchaseUnit->id,
                    'quantity' => $row->quantity,
                    'unit_cost' => $row->packCost,
                ];
                $results[] = $this->result($row, $status, $product, $row->note, $this->stockLabel($row, $purchaseUnit));
            }

            return [
                'results' => $results,
                'receiving' => $this->postOpeningStock($admin, $stockLines, $source, $location),
            ];
        });
    }

    private function createProduct(OpeningStockRow $row, string $sku): Product
    {
        $product = $this->createProductWithPieceUnit($row, $sku);

        if ($row->isBoughtInPacks()) {
            $this->addPurchaseUnit($product, $row);
        }

        return $product;
    }

    private function createProductWithPieceUnit(OpeningStockRow $row, string $sku): Product
    {
        return $this->catalog->create([
            'name' => $row->name,
            'sku' => $sku,
            'cost_price' => $row->pieceCost,
            'minimum_stock' => 0,
            'is_active' => true,
            'units' => [[
                'name' => 'Piece', 'abbreviation' => 'PC', 'conversion_quantity' => 1,
                'price' => $row->pieceRetail, 'price_wholesale' => $row->pieceWholesale,
                'allows_decimal_quantity' => false, 'is_default_sale_unit' => true, 'is_default_purchase_unit' => true,
            ]],
        ]);
    }

    private function addPurchaseUnit(Product $product, OpeningStockRow $row): void
    {
        $this->units->create($product, [
            'name' => $row->unitName,
            'abbreviation' => $row->unitAbbreviation,
            'conversion_quantity' => $row->piecesPerPack,
            'price' => $row->packPrice,
            'price_wholesale' => $row->packPrice,
            'is_default_purchase_unit' => true,
        ]);
    }

    /** The unit the stock was bought in: PC when Isi/Dus is 1, otherwise the pack holding that many. */
    private function purchaseUnit(Product $product, OpeningStockRow $row): ?ProductUnit
    {
        return $product->units()->active()
            ->where('conversion_quantity', $row->piecesPerPack)
            ->orderByDesc('is_base_unit')
            ->first();
    }

    /** @param list<array{product_id: int, unit_id: int, quantity: float, unit_cost: float}> $stockLines */
    private function postOpeningStock(User $admin, array $stockLines, string $source, ?Location $location): ?StockReceiving
    {
        if ($stockLines === []) {
            return null;
        }

        $today = $this->timezones->convertToLocalTime(now(), $this->timezones->getLocationTimeoffset($location), 'Y-m-d');
        $receiving = $this->receivings->createDraft($admin, [
            'received_at' => $today,
            'reason' => StockReceiving::REASON_OPENING_STOCK,
            'notes' => 'Import stok awal dari '.$source,
            'items' => $stockLines,
        ]);

        return $this->receivings->complete($admin, $receiving);
    }

    private function hasOpeningStock(Product $product): bool
    {
        return StockReceivingItem::query()
            ->where('product_id', $product->id)
            ->whereHas('stockReceiving', fn ($receiving) => $receiving
                ->where('reason', StockReceiving::REASON_OPENING_STOCK)
                ->where('status', StockReceiving::STATUS_COMPLETED))
            ->exists();
    }

    /** Highest number already used in "{prefix}-00001" style SKUs, including deleted products. */
    private function lastSkuNumber(string $prefix): int
    {
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';

        return Product::withTrashed()
            ->where('sku', 'like', $prefix.'%')
            ->pluck('sku')
            ->map(fn (string $sku) => preg_match($pattern, $sku, $match) ? (int) $match[1] : 0)
            ->max() ?? 0;
    }

    /** The cashier matches a typed code against SKUs and barcodes, so both must be free. */
    private function nextSku(string $prefix, int &$lastNumber): string
    {
        do {
            $sku = sprintf('%s%05d', $prefix, ++$lastNumber);
        } while (Product::withTrashed()->where('sku', $sku)->exists()
            || ProductBarcode::query()->where('barcode', $sku)->exists());

        return $sku;
    }

    /** A formula cell holds the result Excel saved with the file. */
    private function cellValue(?Cell $cell): mixed
    {
        $value = $cell instanceof Cell\FormulaCell ? $cell->getComputedValue() : $cell?->getValue();

        return is_string($value) ? trim($value) : $value;
    }

    /** "3 KTK (72 PC)", or "6 PC" when bought per piece. */
    private function stockLabel(OpeningStockRow $row, ProductUnit $purchaseUnit): string
    {
        $label = $this->quantity($row->quantity).' '.$purchaseUnit->abbreviation;

        return $row->isBoughtInPacks() ? $label.' ('.$this->quantity($row->pieces()).' PC)' : $label;
    }

    /** @return ImportResult */
    private function result(OpeningStockRow $row, string $status, ?Product $product, ?string $note, ?string $stock = null): array
    {
        return [
            'row' => $row->row,
            'name' => $row->name,
            'status' => $status,
            'sku' => $product?->sku,
            'stock' => $stock,
            'note' => $note,
        ];
    }

    private function quantity(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');
    }
}
