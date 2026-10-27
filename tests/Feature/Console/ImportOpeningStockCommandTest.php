<?php

namespace Tests\Feature\Console;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Catalog\OpeningStockImportService;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Catalog\ProductUnitService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ImportOpeningStockCommandTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['No', 'Nama Barang', 'Qty Beli', 'Satuan', 'Modal/Dus/Unit', 'Isi/Dus', 'Modal/Pcs', 'Jual Grosir/Pcs', 'Jual Eceran/Pcs', 'Jual Grosir/Dus'];

    public function test_it_imports_products_units_prices_and_opening_stock(): void
    {
        [$business, , $inventoryLocation] = $this->tenant();
        $existing = $this->existingTehGelas();
        $file = $this->sheet([
            [1, 'Spix Mie Goreng', 2, 'ktk', 51000, 120, ['f' => 'E3/F3', 'v' => 425], ['f' => 'G3+1000', 'v' => 1425], ['f' => 'H3+2000', 'v' => 3425], ['f' => 'ROUNDUP(E3*1.07/1000,0)*1000', 'v' => 55000]],
            [2, 'Unibis Cream Crackers', 6, 'pcs', 6500, 1, 6500, 7500, 9500, 7000],
            [3, 'Roma Malkist Kelapa', 1, 'krk', 101000, 132, ['f' => 'E5/F5', 'v' => 765.151515151515], ['f' => '', 'v' => 1765.15151515152], ['f' => '', 'v' => 3765.15151515152], 109000],
            [4, 'CLEO CUP', 5, 'ktk', 22000, '', ['f' => 'IFERROR(E6/F6,"")', 'v' => ''], ['f' => 'IFERROR(G6*1.05,"")', 'v' => ''], ['f' => 'IFERROR(G6*1.15,"")', 'v' => ''], 24000],
            [5, 'Chitato', 1, 'ktk', 144000, 60, ['f' => 'E7/F7', 'v' => 2400], '   ', '', 155000],
            [6, 'Teh Gelas Original 175ml', 3, 'KTK', 19000, 24, 791.666666666667, 1791.66666666667, 3791.66666666667, 43000],
        ]);

        $this->assertEquals(['Dibuat' => 4, 'Tambah stok' => 1, 'Dilewati' => 1], $this->import($file));

        $spix = $this->product('Spix Mie Goreng');
        $this->assertSame('UTAMA-00001', $spix->sku);
        $this->assertNull($spix->product_category_id);
        $this->assertSame('425.00', $spix->cost_price);
        $this->assertUnitPrice($spix, 'PC', 1, 3425, 1425, sale: true);
        $this->assertUnitPrice($spix, 'KTK', 120, 55000, 55000, purchase: true);

        $unibis = $this->product('Unibis Cream Crackers');
        $this->assertSame('UTAMA-00002', $unibis->sku);
        $this->assertCount(1, $unibis->units);
        $this->assertUnitPrice($unibis, 'PC', 1, 9500, 7500, sale: true, purchase: true);

        $malkist = $this->product('Roma Malkist Kelapa');
        $this->assertUnitPrice($malkist, 'PC', 1, 3766, 1766, sale: true);
        $this->assertUnitPrice($malkist, 'KTK', 132, 109000, 109000, purchase: true);

        $chitato = $this->product('Chitato');
        $this->assertUnitPrice($chitato, 'PC', 1, 5400, 3400, sale: true);

        $this->assertFalse(Product::query()->where('name', 'CLEO CUP')->exists());
        $this->assertCount(2, $existing->fresh()->units);

        $receiving = StockReceiving::query()->sole();
        $this->assertSame(StockReceiving::REASON_OPENING_STOCK, $receiving->reason);
        $this->assertSame(StockReceiving::STATUS_COMPLETED, $receiving->status);
        $this->assertSame(5, $receiving->items()->count());
        foreach ([[$spix, 240, 425], [$unibis, 6, 6500], [$malkist, 132, 765.1515], [$chitato, 60, 2400], [$existing, 72, 791.6667]] as [$product, $quantity, $averageCost]) {
            $balance = InventoryBalance::query()
                ->where('product_id', $product->id)
                ->where('inventory_location_id', $inventoryLocation->id)
                ->sole();
            $this->assertSame((float) $quantity, (float) $balance->quantity, $product->name);
            $this->assertEqualsWithDelta($averageCost, (float) $balance->average_cost, 0.0001, $product->name);
        }
    }

    public function test_running_the_sheet_again_only_imports_rows_that_were_incomplete(): void
    {
        $this->tenant();
        $rows = [
            [1, 'Spix Mie Goreng', 2, 'ktk', 51000, 120, 425, 1425, 3425, 55000],
            [2, 'CLEO CUP', 5, 'ktk', 22000, '', '', '', '', 24000],
        ];

        $this->assertEquals(['Dibuat' => 1, 'Dilewati' => 1], $this->import($this->sheet($rows)));
        $rows[1] = [2, 'CLEO CUP', 5, 'ktk', 22000, 48, 458.33, 1458.33, 3458.33, 24000];
        $this->assertEquals(['Dibuat' => 1, 'Dilewati' => 1], $this->import($this->sheet($rows)));

        $this->assertSame(2, Product::query()->count());
        $this->assertSame(2, StockReceiving::query()->count());
        $this->assertSame('UTAMA-00002', $this->product('CLEO CUP')->sku);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $this->product('Spix Mie Goreng')->id, 'quantity' => 240]);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $this->product('CLEO CUP')->id, 'quantity' => 240]);
    }

    public function test_the_command_imports_the_october_stock_file_and_its_dry_run_saves_nothing(): void
    {
        [$business] = $this->tenant();

        $this->artisan('products:import-opening-stock', ['business_id' => $business->id, '--dry-run' => true])
            ->expectsOutputToContain('Dry run, tidak ada yang disimpan. Dibuat: 32, Tambah stok: 0, Dilewati: 3')
            ->assertSuccessful();
        $this->assertSame(0, Product::query()->count());
        $this->assertSame(0, StockReceiving::query()->count());

        $this->artisan('products:import-opening-stock', ['business_id' => $business->id])
            ->expectsOutputToContain('Dibuat: 32, Tambah stok: 0, Dilewati: 3')
            ->assertSuccessful();
        $this->assertSame(32, Product::query()->count());
        $this->assertSame(32, StockReceiving::query()->sole()->items()->count());
    }

    /**
     * Runs the import on a test sheet and counts the rows per status.
     *
     * @return array<string, int>
     */
    private function import(string $file): array
    {
        $importer = app(OpeningStockImportService::class);
        $admin = User::query()->where('role', User::ROLE_ADMIN)->firstOrFail();
        ['results' => $results] = $importer->import($admin, $importer->rows($file), basename($file));

        return collect($results)->countBy('status')->all();
    }

    private function assertUnitPrice(Product $product, string $abbreviation, int $conversion, int $retail, int $wholesale, bool $sale = false, bool $purchase = false): void
    {
        $unit = $product->units->firstWhere('abbreviation', $abbreviation);
        $this->assertInstanceOf(ProductUnit::class, $unit, "{$product->name} has no {$abbreviation} unit");
        $this->assertSame((float) $conversion, (float) $unit->conversion_quantity);
        $this->assertSame($conversion === 1, $unit->is_base_unit);
        $this->assertSame($sale, $unit->is_default_sale_unit);
        $this->assertSame($purchase, $unit->is_default_purchase_unit);
        $this->assertSame((float) $retail, (float) $unit->mainRetailPrice()->amount);
        $this->assertSame((float) $wholesale, (float) $unit->mainRetailPrice()->amount_wholesale);
    }

    private function product(string $name): Product
    {
        return Product::query()->where('name', $name)->with('units')->sole();
    }

    private function existingTehGelas(): Product
    {
        $product = app(ProductCatalogService::class)->create([
            'name' => 'Teh Gelas Original 175ml', 'sku' => 'TGO175001', 'cost_price' => 792, 'minimum_stock' => 20,
            'is_active' => true,
            'units' => [[
                'name' => 'Piece', 'abbreviation' => 'PC', 'conversion_quantity' => 1, 'price' => 3792, 'price_wholesale' => 1792,
                'is_default_sale_unit' => true, 'is_default_purchase_unit' => true, 'allows_decimal_quantity' => false,
            ]],
        ]);
        app(ProductUnitService::class)->create($product, [
            'name' => 'Kotak', 'abbreviation' => 'KTK', 'conversion_quantity' => 24, 'price' => 43000, 'price_wholesale' => 43000,
        ]);

        return $product;
    }

    /** @return array{Business, Location, InventoryLocation} */
    private function tenant(): array
    {
        $business = Business::query()->create(['name' => 'Toko Johor', 'slug' => 'toko-johor', 'status' => Business::STATUS_ACTIVE]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id, 'name' => 'Lokasi Utama', 'code' => 'UTAMA', 'is_active' => true,
        ]);
        app(TenantContext::class)->set($business, $location, false);
        $inventoryLocation = InventoryLocation::query()->create([
            'business_id' => $business->id, 'location_id' => $location->id, 'name' => 'Gudang Utama',
            'code' => 'MAIN', 'type' => 'store', 'is_default' => true, 'is_active' => true,
        ]);
        User::factory()->admin()->create(['business_id' => $business->id]);

        return [$business, $location, $inventoryLocation];
    }

    /**
     * Writes a minimal .xlsx whose formula cells carry Excel's cached result, the way a
     * saved workbook does. A cell is a plain value or ['f' => formula, 'v' => cached value].
     *
     * @param  list<list<int|float|string|array{f: string, v: int|float|string}>>  $rows
     */
    private function sheet(array $rows): string
    {
        $xml = '';
        foreach ([self::HEADER, ...$rows] as $index => $cells) {
            $number = $index + 1;
            $xml .= "<row r=\"{$number}\">";
            foreach (array_values($cells) as $column => $cell) {
                $reference = chr(65 + $column).$number;
                $formula = is_array($cell) ? '<f>'.htmlspecialchars($cell['f']).'</f>' : '';
                $value = is_array($cell) ? $cell['v'] : $cell;
                $xml .= is_string($value) && ! is_array($cell)
                    ? "<c r=\"{$reference}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".htmlspecialchars($value).'</t></is></c>'
                    : "<c r=\"{$reference}\"".(is_string($value) ? ' t="str"' : '').">{$formula}<v>{$value}</v></c>";
            }
            $xml .= '</row>';
        }

        $path = tempnam(sys_get_temp_dir(), 'stock').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }
}
