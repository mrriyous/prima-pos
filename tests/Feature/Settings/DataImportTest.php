<?php

namespace Tests\Feature\Settings;

use App\Jobs\ProcessDataImport;
use App\Models\DataImport;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Import\DataImportProcessor;
use App\Services\Import\DataImportTemplateService;
use App\Services\Import\ProductDataImportService;
use App\Services\Import\SpreadsheetReader;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_queue_a_product_import_and_see_it_in_history(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko']);
        $file = $this->productWorkbook();

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_PRODUCTS,
            'file' => $this->upload($file, 'produk.xlsx'),
        ])->assertRedirect(route('data-imports.index'));

        $import = DataImport::query()->sole();
        $this->assertSame(DataImport::STATUS_QUEUED, $import->status);
        Storage::disk('local')->assertExists($import->stored_path);
        Queue::assertPushed(ProcessDataImport::class, fn ($job) => $job->importId === $import->id);

        $this->actingAs($admin)->get(route('data-imports.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/DataImport')
                ->where('imports.data.0.file_name', 'produk.xlsx')
                ->where('imports.data.0.status', DataImport::STATUS_QUEUED));
    }

    public function test_import_history_returns_the_complete_error_list_for_task_details(): void
    {
        $admin = User::factory()->admin()->create();
        $errors = collect(range(1, 12))->map(fn (int $number): string => "Kesalahan {$number}")->all();
        DataImport::query()->create([
            'business_id' => $admin->business_id,
            'location_id' => null,
            'created_by' => $admin->id,
            'type' => DataImport::TYPE_PRODUCTS,
            'status' => DataImport::STATUS_FAILED,
            'original_filename' => 'produk-gagal.xlsx',
            'stored_path' => 'data-imports/produk-gagal.xlsx',
            'file_checksum' => str_repeat('a', 64),
            'failed_count' => count($errors),
            'errors' => $errors,
        ]);

        $this->actingAs($admin)->get(route('data-imports.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/DataImport')
                ->where('imports.data.0.errors', $errors));
    }

    public function test_stock_workbook_is_routed_by_its_sheet_when_submitted_with_product_type(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_PRODUCTS,
            'location_id' => $admin->location_id,
            'file' => $this->upload($this->stockWorkbook(), 'stok-awal.xlsx'),
        ])->assertSessionHasNoErrors();

        $import = DataImport::query()->sole();
        $this->assertSame(DataImport::TYPE_OPENING_STOCK, $import->type);
        $this->assertSame($admin->location_id, $import->location_id);
        Queue::assertPushed(ProcessDataImport::class, fn ($job) => $job->importId === $import->id);
    }

    public function test_background_job_imports_products_units_barcodes_and_prices(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        app(TenantContext::class)->set($admin->business, $admin->location);
        ProductCategory::query()->create([
            'name' => 'Kategori Lama', 'code' => 'MIN', 'slug' => 'kategori-lama',
            'description' => 'Tetap dipertahankan', 'is_active' => false,
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_PRODUCTS,
            'file' => $this->upload($this->productWorkbook(), 'produk.xlsx'),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();

        $this->runJob($import);

        $import->refresh();
        $this->assertSame(DataImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->success_count);
        $product = Product::query()->where('sku', 'PRD001')->with('units.barcodes')->sole();
        $this->assertSame('Kopi ABC', $product->name);
        $this->assertSame('Minuman', $product->category->name);
        $this->assertSame('Tetap dipertahankan', $product->category->description);
        $this->assertTrue($product->category->is_active);
        $this->assertCount(2, $product->units);
        $base = $product->units->firstWhere('abbreviation', 'PC');
        $box = $product->units->firstWhere('abbreviation', 'DUS');
        $this->assertTrue($base->is_base_unit);
        $this->assertTrue($base->is_default_sale_unit);
        $this->assertTrue($base->is_default_purchase_unit);
        $this->assertSame('899000000001', $base->barcodes->sole()->barcode);
        $this->assertSame(2000.0, (float) $base->mainRetailPrice()->amount);
        $this->assertSame(1800.0, (float) $base->mainRetailPrice()->amount_wholesale);
        $this->assertSame(12.0, (float) $box->conversion_quantity);
        $this->assertFalse($box->is_default_sale_unit);
        $this->assertFalse($box->is_default_purchase_unit);
        $this->assertSame('899000000012', $box->barcodes->sole()->barcode);
        $this->assertSame(22000.0, (float) $box->mainRetailPrice()->amount);
        $this->assertSame(21000.0, (float) $box->mainRetailPrice()->amount_wholesale);
    }

    public function test_opening_stock_import_creates_products_catalog_data_and_receiving(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $location = $admin->location;

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $location->id,
            'file' => $this->upload($this->stockWorkbook(), 'stok-awal.xlsx'),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();

        $this->runJob($import);

        $import->refresh();
        $this->assertSame(DataImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(3, $import->success_count);
        $receiving = StockReceiving::query()->sole();
        $this->assertSame(StockReceiving::REASON_OPENING_STOCK, $receiving->reason);
        $this->assertSame($receiving->number, $import->result_reference);
        $product = Product::query()->where('sku', 'PRD001')->with('units.barcodes')->sole();
        $unit = $product->units->sole();
        $this->assertSame('Kopi ABC', $product->name);
        $this->assertSame(1100.0, (float) $product->cost_price);
        $this->assertSame('Piece', $unit->name);
        $this->assertSame('PC', $unit->abbreviation);
        $this->assertSame('899100000101', $unit->barcodes->sole()->barcode);
        $this->assertSame(2000.0, (float) $unit->mainRetailPrice()->amount);
        $this->assertSame(1800.0, (float) $unit->mainRetailPrice()->amount_wholesale);
        $packProduct = Product::query()->where('sku', 'PRD002')->with('units.barcodes')->sole();
        $packUnit = $packProduct->units->firstWhere('abbreviation', 'DUS');
        $this->assertSame(10000.0, (float) $packProduct->cost_price);
        $this->assertSame(12.0, (float) $packUnit->conversion_quantity);
        $this->assertSame('899100000102', $packUnit->barcodes->sole()->barcode);
        $this->assertSame(144000.0, (float) $packUnit->mainRetailPrice()->amount);
        $this->assertSame(132000.0, (float) $packUnit->mainRetailPrice()->amount_wholesale);
        $productWithoutBarcode = Product::query()->where('sku', 'PRD003')->with('units.barcodes')->sole();
        $this->assertTrue($productWithoutBarcode->units->sole()->barcodes->isEmpty());
        $inventoryLocation = InventoryLocation::withoutGlobalScopes()->where('location_id', $location->id)->firstOrFail();
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('product_id', $product->id)
            ->where('inventory_location_id', $inventoryLocation->id)
            ->sole();
        $this->assertSame(5.0, (float) $balance->quantity);
        $this->assertSame(1100.0, (float) $balance->average_cost);
        $this->assertDatabaseHas('inventory_cost_layers', ['inventory_balance_id' => $balance->id, 'original_quantity' => 5, 'remaining_quantity' => 5, 'original_merchandise_value' => 5500]);
        $packBalance = InventoryBalance::withoutGlobalScopes()
            ->where('product_id', $packProduct->id)
            ->where('inventory_location_id', $inventoryLocation->id)
            ->sole();
        $this->assertSame(36.0, (float) $packBalance->quantity);
        $this->assertSame(10000.0, (float) $packBalance->average_cost);
    }

    public function test_opening_stock_import_groups_units_by_sku_and_preserves_each_units_values(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['MULTI001', 'Kopi Multi Unit', '899200000012', 'DUS', 5, 12, 120000, 165000, 150000],
                ['MULTI001', 'Kopi Multi Unit', '899200000001', 'PCS', 20, 1, 11000, 15000, 14000],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-multi-unit.xlsx'),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();

        $this->runJob($import);

        $this->assertSame(DataImport::STATUS_COMPLETED, $import->fresh()->status);
        $this->assertSame(2, $import->fresh()->success_count);
        $product = Product::query()->where('sku', 'MULTI001')->with('units.barcodes')->sole();
        $this->assertSame(11000.0, (float) $product->cost_price);
        $this->assertCount(2, $product->units);
        $piece = $product->units->firstWhere('abbreviation', 'PC');
        $box = $product->units->firstWhere('abbreviation', 'DUS');
        $this->assertTrue($piece->is_base_unit);
        $this->assertFalse($piece->is_default_purchase_unit);
        $this->assertSame('899200000001', $piece->barcodes->sole()->barcode);
        $this->assertSame(15000.0, (float) $piece->mainRetailPrice()->amount);
        $this->assertSame(14000.0, (float) $piece->mainRetailPrice()->amount_wholesale);
        $this->assertSame(12.0, (float) $box->conversion_quantity);
        $this->assertTrue($box->is_default_purchase_unit);
        $this->assertSame('899200000012', $box->barcodes->sole()->barcode);
        $this->assertSame(165000.0, (float) $box->mainRetailPrice()->amount);
        $this->assertSame(150000.0, (float) $box->mainRetailPrice()->amount_wholesale);
        $receivingItems = StockReceiving::query()->sole()->items()->with('unit')->get()->keyBy(fn ($item) => $item->unit->abbreviation);
        $this->assertCount(2, $receivingItems);
        $this->assertSame(20.0, (float) $receivingItems['PC']->quantity);
        $this->assertSame(11000.0, (float) $receivingItems['PC']->unit_cost);
        $this->assertSame(5.0, (float) $receivingItems['DUS']->quantity);
        $this->assertSame(120000.0, (float) $receivingItems['DUS']->unit_cost);

        $inventoryLocation = InventoryLocation::withoutGlobalScopes()
            ->where('location_id', $admin->location_id)
            ->firstOrFail();
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('product_id', $product->id)
            ->where('inventory_location_id', $inventoryLocation->id)
            ->sole();
        $this->assertSame(80.0, (float) $balance->quantity);
    }

    public function test_opening_stock_import_allows_zero_quantity_to_configure_a_unit_without_receiving_stock(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['PRICE001', 'Produk Harga Per Unit', '899300000001', 'PCS', 0, 1, 11000, 15000, 14000],
                ['PRICE001', 'Produk Harga Per Unit', '899300000012', 'DUS', 5, 12, 120000, 165000, 150000],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-unit-tanpa-qty.xlsx'),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();

        $this->runJob($import);

        $this->assertSame(DataImport::STATUS_COMPLETED, $import->fresh()->status);
        $this->assertSame(2, $import->fresh()->success_count);
        $product = Product::query()->where('sku', 'PRICE001')->with('units.barcodes')->sole();
        $piece = $product->units->firstWhere('abbreviation', 'PC');
        $box = $product->units->firstWhere('abbreviation', 'DUS');
        $this->assertSame(15000.0, (float) $piece->mainRetailPrice()->amount);
        $this->assertSame(14000.0, (float) $piece->mainRetailPrice()->amount_wholesale);
        $this->assertSame(165000.0, (float) $box->mainRetailPrice()->amount);
        $this->assertSame(150000.0, (float) $box->mainRetailPrice()->amount_wholesale);

        $receivingItems = StockReceiving::query()->sole()->items()->with('unit')->get();
        $this->assertCount(1, $receivingItems);
        $this->assertSame('DUS', $receivingItems->sole()->unit->abbreviation);
        $this->assertSame(5.0, (float) $receivingItems->sole()->quantity);

        $inventoryLocation = InventoryLocation::withoutGlobalScopes()
            ->where('location_id', $admin->location_id)
            ->firstOrFail();
        $balance = InventoryBalance::withoutGlobalScopes()
            ->where('product_id', $product->id)
            ->where('inventory_location_id', $inventoryLocation->id)
            ->sole();
        $this->assertSame(60.0, (float) $balance->quantity);
    }

    public function test_opening_stock_import_requires_at_least_one_positive_quantity(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['NOSTOCK001', 'Produk Tanpa Stok', '', 'PCS', 0, 1, 1000, 2000, 1800],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-semua-nol.xlsx'),
        ])->assertSessionHasNoErrors();
        $this->runJob(DataImport::query()->sole());

        $import = DataImport::query()->sole();
        $this->assertSame(DataImport::STATUS_FAILED, $import->status);
        $this->assertContains(
            'Sheet Stok Awal harus memiliki minimal satu baris dengan QTY lebih dari nol.',
            $import->errors,
        );
        $this->assertFalse(Product::query()->where('sku', 'NOSTOCK001')->exists());
    }

    public function test_opening_stock_import_rejects_duplicate_units_for_one_sku_atomically(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['VALID001', 'Produk Valid', '', 'PCS', 2, 1, 1000, 2000, 1800],
                ['DUPUNIT001', 'Produk Duplikat Unit', '', 'PC', 2, 1, 1000, 2000, 1800],
                ['DUPUNIT001', 'Produk Duplikat Unit', '', 'PCS', 3, 1, 1000, 2000, 1800],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-unit-ganda.xlsx'),
        ])->assertSessionHasNoErrors();
        $this->runJob(DataImport::query()->sole());

        $import = DataImport::query()->sole();
        $this->assertSame(DataImport::STATUS_FAILED, $import->status);
        $this->assertContains('Baris 4: satuan PC ganda untuk SKU DUPUNIT001.', $import->errors);
        $this->assertFalse(Product::query()->whereIn('sku', ['VALID001', 'DUPUNIT001'])->exists());
        $this->assertFalse(StockReceiving::query()->exists());
    }

    public function test_opening_stock_import_rejects_inconsistent_names_for_one_sku(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['NAME001', 'Nama Pertama', '', 'PCS', 2, 1, 1000, 2000, 1800],
                ['NAME001', 'Nama Berbeda', '', 'DUS', 3, 12, 10000, 22000, 21000],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-nama-berbeda.xlsx'),
        ])->assertSessionHasNoErrors();
        $this->runJob(DataImport::query()->sole());

        $import = DataImport::query()->sole();
        $this->assertSame(DataImport::STATUS_FAILED, $import->status);
        $this->assertContains('Baris 3: NAMA untuk SKU NAME001 harus sama dengan baris sebelumnya.', $import->errors);
        $this->assertFalse(Product::query()->where('sku', 'NAME001')->exists());
    }

    public function test_invalid_product_file_fails_without_partial_writes(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Produk' => [
                ['SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN', 'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER', 'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS'],
                ['BAD001', '', '', 'MIN', 'Minuman', 'Piece', 'PC', 1, 1000, 2000, 1800, 0, 'Tidak', 'Ya'],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_PRODUCTS,
            'file' => $this->upload($path, 'rusak.xlsx'),
        ]);
        $import = DataImport::query()->sole();
        $this->runJob($import);

        $this->assertSame(DataImport::STATUS_FAILED, $import->fresh()->status);
        $this->assertNotEmpty($import->fresh()->errors);
        $this->assertFalse(Product::query()->where('sku', 'BAD001')->exists());
    }

    public function test_product_import_requires_exactly_one_unit_with_contents_one(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $path = $this->workbook([
            'Produk' => [
                ['SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN', 'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER', 'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS'],
                ['NOBASE001', 'Produk Tanpa Satuan Dasar', '', '', '', 'Dus', 'DUS', 12, 1000, 12000, 11000, 0, 'Tidak', 'Ya'],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_PRODUCTS,
            'file' => $this->upload($path, 'produk-tanpa-satuan-dasar.xlsx'),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->runJob($import);

        $this->assertSame(DataImport::STATUS_FAILED, $import->fresh()->status);
        $this->assertContains(
            'SKU NOBASE001 harus memiliki tepat satu satuan dengan ISI SATUAN 1.',
            $import->fresh()->errors,
        );
        $this->assertFalse(Product::query()->where('sku', 'NOBASE001')->exists());
    }

    public function test_opening_stock_import_rejects_existing_sku_without_partial_writes(): void
    {
        Storage::fake('local');
        Queue::fake();
        $admin = User::factory()->admin()->create();
        app(TenantContext::class)->set($admin->business, $admin->location);
        $this->seedProduct([
            'name' => 'Produk Lama', 'sku' => 'DUP001', 'unit' => 'PC', 'cost_price' => 1000,
            'average_cost_price' => 0, 'stock_quantity' => 0, 'minimum_stock' => 0,
            'selling_price' => 2000, 'is_active' => true,
        ]);
        $path = $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['NEW001', 'Produk Baru', '', 'PCS', 5, 1, 1000, 2000, 1800],
                ['DUP001', 'Produk Duplikat', '', 'PCS', 3, 1, 1000, 2000, 1800],
            ],
        ]);

        $this->actingAs($admin)->post(route('data-imports.store'), [
            'type' => DataImport::TYPE_OPENING_STOCK,
            'location_id' => $admin->location_id,
            'file' => $this->upload($path, 'stok-duplikat.xlsx'),
        ])->assertSessionHasNoErrors();
        $this->runJob(DataImport::query()->sole());

        $this->assertSame(DataImport::STATUS_FAILED, DataImport::query()->sole()->status);
        $this->assertFalse(Product::query()->where('sku', 'NEW001')->exists());
        $this->assertFalse(StockReceiving::query()->exists());
    }

    public function test_manager_cannot_access_data_import_settings(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('data-imports.index'))->assertForbidden();
    }

    public function test_admin_can_download_both_excel_templates(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('data-imports.templates.products'))
            ->assertOk()
            ->assertDownload('template-import-produk.xlsx');
        $this->actingAs($admin)
            ->get(route('data-imports.templates.opening-stock', ['location_id' => $admin->location_id]))
            ->assertOk()
            ->assertDownload('template-stok-awal-utama.xlsx');
    }

    public function test_product_template_contains_valid_examples_in_one_sheet(): void
    {
        $admin = User::factory()->admin()->create();
        app(TenantContext::class)->set($admin->business, $admin->location);
        $this->actingAs($admin);
        $path = app(DataImportTemplateService::class)->productTemplate();
        $sheets = app(SpreadsheetReader::class)->read($path);

        $this->assertSame(['Produk'], array_keys($sheets));
        $this->assertCount(6, $sheets['Produk']);
        $this->assertSame(
            ['SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN', 'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER', 'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS'],
            $sheets['Produk'][0]['values'],
        );
        $this->assertSame('CONTOH-001', $sheets['Produk'][1]['values'][0]);
        $this->assertSame('CONTOH-001', $sheets['Produk'][2]['values'][0]);
        $this->assertSame(12, $sheets['Produk'][2]['values'][7]);

        $result = app(ProductDataImportService::class)->import($admin, $path);

        $this->assertSame(['total' => 5, 'successful' => 5], $result);
        $this->assertSame(3, Product::query()->whereIn('sku', ['CONTOH-001', 'CONTOH-002', 'CONTOH-003'])->count());
        $this->assertSame(2, ProductCategory::query()->whereIn('code', ['CTH-MIN', 'CTH-SMB'])->count());
    }

    public function test_opening_stock_template_demonstrates_multiple_units_for_one_product(): void
    {
        $path = app(DataImportTemplateService::class)->openingStockTemplate();
        $rows = app(SpreadsheetReader::class)->read($path)['Stok Awal'];

        $this->assertCount(5, $rows);
        $this->assertSame(
            ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
            $rows[0]['values'],
        );
        $this->assertSame('STOK-001', $rows[1]['values'][0]);
        $this->assertSame(0, $rows[1]['values'][4]);
        $this->assertSame('STOK-001', $rows[2]['values'][0]);
        $this->assertSame('DUS', $rows[2]['values'][3]);
        $this->assertSame('', $rows[4]['values'][2]);
    }

    private function runJob(DataImport $import): void
    {
        (new ProcessDataImport($import->id))->handle(app(DataImportProcessor::class), app(TenantContext::class));
    }

    private function productWorkbook(): string
    {
        return $this->workbook([
            'Produk' => [
                ['SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN', 'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER', 'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS'],
                ['PRD001', 'Kopi ABC', '899000000001', 'MIN', 'Minuman', 'Piece', 'PC', 1, 1000, 2000, 1800, 5, 'Tidak', 'Ya'],
                ['PRD001', 'Kopi ABC', '899000000012', 'MIN', 'Minuman', 'Dus', 'DUS', 12, 1000, 22000, 21000, 5, 'Tidak', 'Ya'],
            ],
        ]);
    }

    private function stockWorkbook(): string
    {
        return $this->workbook([
            'Stok Awal' => [
                ['SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN', 'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN'],
                ['PRD001', 'Kopi ABC', '899100000101', 'PCS', 5, 1, 1100, 2000, 1800],
                ['PRD002', 'Air Mineral 600 ml', '899100000102', 'DUS', 3, 12, 120000, 144000, 132000],
                ['PRD003', 'Gula Pasir', '', 'KG', 2, 1, 15000, 17500, 16500],
            ],
        ]);
    }

    /** @param array<string, list<list<mixed>>> $sheets */
    private function workbook(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($sheets as $index => $rows) {
            $sheet = $index === array_key_first($sheets)
                ? $writer->getCurrentSheet()
                : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($index);
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return $path;
    }

    private function upload(string $path, string $name): UploadedFile
    {
        return new UploadedFile(
            $path,
            $name,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }
}
