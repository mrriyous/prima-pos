<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Catalog\ProductBarcodeService;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Catalog\ProductUnitService;
use App\Services\Inventory\StockReceivingService;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductSeeder extends Seeder
{
    /**
     * Seed 50 produk retail Indonesia (minimarket / warung) untuk satu bisnis.
     */
    public function run(?int $businessId = null): void
    {
        $business = $businessId === null
            ? Business::query()->orderBy('id')->firstOrFail()
            : Business::query()->findOrFail($businessId);
        $inventoryLocation = InventoryLocation::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        if (! $inventoryLocation instanceof InventoryLocation) {
            throw new RuntimeException("Bisnis {$business->id} tidak memiliki lokasi inventori aktif.");
        }

        $admin = User::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if (! $admin instanceof User) {
            throw new RuntimeException("Bisnis {$business->id} tidak memiliki Admin aktif untuk mencatat penerimaan stok.");
        }

        $location = Location::withoutGlobalScopes()->find($inventoryLocation->location_id);
        app(TenantContext::class)->set($business, $location, false);

        DB::transaction(function () use ($admin): void {
            $this->seedProducts($admin);
        });
    }

    private function seedProducts(User $admin): void
    {
        $categories = $this->seedCategories();
        $purchasedItems = [];

        foreach ($this->products() as $item) {
            $selling = (int) $item['selling_price'];
            $cost = (int) round($selling * $item['cost_ratio']);
            $data = [
                'product_category_id' => $categories[$item['category']],
                'name' => $item['name'],
                'sku' => $item['sku'],
                'cost_price' => $cost,
                'minimum_stock' => $item['minimum_stock'],
                'is_active' => true,
            ];
            $base = [
                'name' => $item['unit'] === 'PC' ? 'Piece' : str($item['unit'])->ucfirst()->toString(),
                'abbreviation' => $item['unit'],
                'price' => $selling,
            ];
            $existing = Product::query()->where('sku', $item['sku'])->first();

            if ($existing instanceof Product) {
                app(ProductCatalogService::class)->update($existing, $data);
                $this->syncUnits($existing, $base, $item);

                continue;
            }

            $product = app(ProductCatalogService::class)->create([
                ...$data,
                'unit_name' => $base['name'],
                'unit_abbreviation' => $base['abbreviation'],
                'price' => $base['price'],
                'barcode' => $item['barcode'],
            ]);
            $this->syncUnits($product, $base, $item);
            $purchasedItems[] = [
                'product_id' => $product->id,
                'unit_id' => $product->units()->where('is_base_unit', true)->firstOrFail()->id,
                'quantity' => $item['stock'],
                'unit_cost' => $cost,
            ];
        }

        if ($purchasedItems === []) {
            return;
        }

        $receivings = app(StockReceivingService::class);
        $receiving = $receivings->createDraft($admin, [
            'received_at' => now()->toDateTimeString(),
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
            'notes' => 'Pembelian produk contoh dari product seeder',
            'items' => $purchasedItems,
        ]);
        $receivings->complete($admin, $receiving);
    }

    /**
     * Brings the product's units and barcodes to the seed definition. The services
     * only write what differs, so re-running the seeder adds no rows.
     *
     * @param  array{name: string, abbreviation: string, price: int}  $base
     * @param  array{barcode: string, additional_units?: list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string}>}  $item
     */
    private function syncUnits(Product $product, array $base, array $item): void
    {
        $units = app(ProductUnitService::class);
        $baseUnit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $units->update($baseUnit, [...$base, 'is_default_sale_unit' => true, 'is_default_purchase_unit' => ($item['additional_units'] ?? []) === []]);
        $this->ensureBarcode($baseUnit, $item['barcode']);

        foreach ($item['additional_units'] ?? [] as $definition) {
            $data = [...$definition, 'is_default_purchase_unit' => true];
            $unit = $product->units()->where('abbreviation', $definition['abbreviation'])->first();
            $unit = $unit instanceof ProductUnit ? $units->update($unit, $data) : $units->create($product, $data);
            $this->ensureBarcode($unit, $definition['barcode']);
        }
    }

    private function ensureBarcode(ProductUnit $unit, string $barcode): void
    {
        if (! $unit->barcodes()->where('barcode', $barcode)->exists()) {
            app(ProductBarcodeService::class)->create($unit, ['barcode' => $barcode]);
        }
    }

    /**
     * @return array<string, int>
     */
    private function seedCategories(): array
    {
        $definitions = [
            ['code' => 'MKN', 'name' => 'Makanan Instan'],
            ['code' => 'MNM', 'name' => 'Minuman'],
            ['code' => 'SNK', 'name' => 'Snack'],
            ['code' => 'SMB', 'name' => 'Sembako'],
            ['code' => 'BMD', 'name' => 'Bumbu Dapur'],
            ['code' => 'PRW', 'name' => 'Perawatan Diri'],
            ['code' => 'RTG', 'name' => 'Rumah Tangga'],
        ];

        $map = [];
        foreach ($definitions as $definition) {
            $slug = str($definition['name'])->slug()->toString();
            $category = ProductCategory::query()->firstOrCreate(
                ['business_id' => app(TenantContext::class)->businessId(), 'slug' => $slug],
                [
                    'name' => $definition['name'],
                    'code' => $definition['code'],
                    'is_active' => true,
                ],
            );

            if ($category->code !== $definition['code'] || ! $category->is_active) {
                $category->forceFill([
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    'is_active' => true,
                ])->save();
            }

            $map[$definition['code']] = $category->id;
        }

        return $map;
    }

    /**
     * @return list<array{
     *     category: string,
     *     name: string,
     *     sku: string,
     *     barcode: string,
     *     unit: string,
     *     selling_price: int,
     *     cost_ratio: float,
     *     stock: int,
     *     minimum_stock: int,
     *     additional_units?: list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string}>
     * }>
     */
    private function products(): array
    {
        return [
            // Makanan instan
            ['category' => 'MKN', 'name' => 'Indomie Goreng 85g', 'sku' => 'MKN-001', 'barcode' => '8996001301055', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 120, 'minimum_stock' => 24, 'additional_units' => [
                ['name' => 'Dus', 'abbreviation' => 'DUS', 'conversion_quantity' => 40, 'price' => 132000, 'barcode' => '8996001391056'],
            ]],
            ['category' => 'MKN', 'name' => 'Indomie Soto Mie 70g', 'sku' => 'MKN-002', 'barcode' => '8996001300010', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 96, 'minimum_stock' => 24],
            ['category' => 'MKN', 'name' => 'Mie Sedaap Goreng 90g', 'sku' => 'MKN-003', 'barcode' => '8998866100315', 'unit' => 'PC', 'selling_price' => 3400, 'cost_ratio' => 0.78, 'stock' => 88, 'minimum_stock' => 24],
            ['category' => 'MKN', 'name' => 'Pop Mie Ayam 75g', 'sku' => 'MKN-004', 'barcode' => '8996001302519', 'unit' => 'PC', 'selling_price' => 5500, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'MKN', 'name' => 'Sarimi Isi 2 Ayam Bawang', 'sku' => 'MKN-005', 'barcode' => '8998866101022', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.77, 'stock' => 60, 'minimum_stock' => 12],

            // Minuman
            ['category' => 'MNM', 'name' => 'Aqua 600ml', 'sku' => 'MNM-001', 'barcode' => '8886008101053', 'unit' => 'PC', 'selling_price' => 4000, 'cost_ratio' => 0.72, 'stock' => 144, 'minimum_stock' => 36, 'additional_units' => [
                ['name' => 'Dus', 'abbreviation' => 'DUS', 'conversion_quantity' => 24, 'price' => 90000, 'barcode' => '8886008191054'],
            ]],
            ['category' => 'MNM', 'name' => 'Le Minerale 600ml', 'sku' => 'MNM-002', 'barcode' => '8996007100264', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.70, 'stock' => 120, 'minimum_stock' => 36],
            ['category' => 'MNM', 'name' => 'Teh Botol Sosro 450ml', 'sku' => 'MNM-003', 'barcode' => '8991002101054', 'unit' => 'PC', 'selling_price' => 6000, 'cost_ratio' => 0.74, 'stock' => 64, 'minimum_stock' => 16, 'additional_units' => [
                ['name' => 'Dus', 'abbreviation' => 'DUS', 'conversion_quantity' => 12, 'price' => 68000, 'barcode' => '8991002191055'],
            ]],
            ['category' => 'MNM', 'name' => 'Ultra Milk Cokelat 250ml', 'sku' => 'MNM-004', 'barcode' => '8998009010015', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Indomilk Kids Stroberi 115ml', 'sku' => 'MNM-005', 'barcode' => '8992753722013', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.75, 'stock' => 56, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Pocari Sweat 500ml', 'sku' => 'MNM-006', 'barcode' => '8991002105014', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'MNM', 'name' => 'Fruit Tea Apple 350ml', 'sku' => 'MNM-007', 'barcode' => '8991002103508', 'unit' => 'PC', 'selling_price' => 5500, 'cost_ratio' => 0.74, 'stock' => 52, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Coca-Cola Kaleng 320ml', 'sku' => 'MNM-008', 'barcode' => '8992761111014', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 60, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Sprite Kaleng 320ml', 'sku' => 'MNM-009', 'barcode' => '8992761112011', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 54, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Floridina Orange 350ml', 'sku' => 'MNM-010', 'barcode' => '8998866201012', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 18],
            ['category' => 'MNM', 'name' => 'Good Day Cappuccino 20g', 'sku' => 'MNM-011', 'barcode' => '8996001320010', 'unit' => 'PC', 'selling_price' => 2000, 'cost_ratio' => 0.70, 'stock' => 100, 'minimum_stock' => 24],
            ['category' => 'MNM', 'name' => 'Kopi Kapal Api Special Mix 25g', 'sku' => 'MNM-012', 'barcode' => '8996001303011', 'unit' => 'PC', 'selling_price' => 1500, 'cost_ratio' => 0.68, 'stock' => 150, 'minimum_stock' => 36],
            ['category' => 'MNM', 'name' => 'Torabika Creamy Latte 25g', 'sku' => 'MNM-013', 'barcode' => '8996001321017', 'unit' => 'PC', 'selling_price' => 2500, 'cost_ratio' => 0.70, 'stock' => 90, 'minimum_stock' => 24],

            // Snack
            ['category' => 'SNK', 'name' => 'Chitato Sapi Panggang 68g', 'sku' => 'SNK-001', 'barcode' => '8998866400683', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 42, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Qtela Singkong Original 60g', 'sku' => 'SNK-002', 'barcode' => '8998866400607', 'unit' => 'PC', 'selling_price' => 10000, 'cost_ratio' => 0.75, 'stock' => 38, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Taro Net Seaweed 32g', 'sku' => 'SNK-003', 'barcode' => '8998866400324', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 55, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Biskuat Cokelat 120g', 'sku' => 'SNK-004', 'barcode' => '8996001321201', 'unit' => 'PC', 'selling_price' => 9000, 'cost_ratio' => 0.75, 'stock' => 44, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Roma Kelapa 300g', 'sku' => 'SNK-005', 'barcode' => '8996001323007', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.76, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'SNK', 'name' => 'Better Sandwich Biscuit 112g', 'sku' => 'SNK-006', 'barcode' => '8996001321126', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Nextar Brownies Soft 42g', 'sku' => 'SNK-007', 'barcode' => '8996001320420', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.73, 'stock' => 66, 'minimum_stock' => 16],
            ['category' => 'SNK', 'name' => 'Good Time Cookies Choco Chip 72g', 'sku' => 'SNK-008', 'barcode' => '8996001320721', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.75, 'stock' => 36, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Gery Saluut Malkist 110g', 'sku' => 'SNK-009', 'barcode' => '8996001321108', 'unit' => 'PC', 'selling_price' => 7500, 'cost_ratio' => 0.74, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Kacang Garuda Roasted 100g', 'sku' => 'SNK-010', 'barcode' => '8996001321009', 'unit' => 'PC', 'selling_price' => 11000, 'cost_ratio' => 0.76, 'stock' => 28, 'minimum_stock' => 8],

            // Sembako
            ['category' => 'SMB', 'name' => 'Minyak Goreng Bimoli 1L', 'sku' => 'SMB-001', 'barcode' => '8999999001001', 'unit' => 'PC', 'selling_price' => 22000, 'cost_ratio' => 0.88, 'stock' => 36, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Minyak Goreng Filma 2L', 'sku' => 'SMB-002', 'barcode' => '8999999002008', 'unit' => 'PC', 'selling_price' => 42000, 'cost_ratio' => 0.88, 'stock' => 24, 'minimum_stock' => 6],
            ['category' => 'SMB', 'name' => 'Gula Pasir Gulaku 1kg', 'sku' => 'SMB-003', 'barcode' => '8999999003005', 'unit' => 'PC', 'selling_price' => 17500, 'cost_ratio' => 0.90, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'SMB', 'name' => 'Beras Ramos Premium 5kg', 'sku' => 'SMB-004', 'barcode' => '8999999004002', 'unit' => 'PC', 'selling_price' => 78000, 'cost_ratio' => 0.92, 'stock' => 18, 'minimum_stock' => 4],
            ['category' => 'SMB', 'name' => 'Tepung Terigu Segitiga Biru 1kg', 'sku' => 'SMB-005', 'barcode' => '8999999005009', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.85, 'stock' => 32, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Mentega Blue Band 200g', 'sku' => 'SMB-006', 'barcode' => '8999999006006', 'unit' => 'PC', 'selling_price' => 15000, 'cost_ratio' => 0.80, 'stock' => 26, 'minimum_stock' => 6],
            ['category' => 'SMB', 'name' => 'Susu Kental Manis Frisian Flag 370g', 'sku' => 'SMB-007', 'barcode' => '8999999007003', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.82, 'stock' => 34, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Telur Ayam Negeri (tray 30 butir)', 'sku' => 'SMB-008', 'barcode' => '8999999008000', 'unit' => 'tray', 'selling_price' => 62000, 'cost_ratio' => 0.88, 'stock' => 12, 'minimum_stock' => 3],

            // Bumbu dapur
            ['category' => 'BMD', 'name' => 'Kecap Manis Bango 135ml', 'sku' => 'BMD-001', 'barcode' => '8999999010010', 'unit' => 'PC', 'selling_price' => 10000, 'cost_ratio' => 0.78, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'BMD', 'name' => 'Saus Sambal ABC 135ml', 'sku' => 'BMD-002', 'barcode' => '8999999010027', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.76, 'stock' => 45, 'minimum_stock' => 10],
            ['category' => 'BMD', 'name' => 'Masako Ayam 9g (isi 10)', 'sku' => 'BMD-003', 'barcode' => '8999999010034', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Royco Ayam 9g (isi 10)', 'sku' => 'BMD-004', 'barcode' => '8999999010041', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Garam Dolpin 250g', 'sku' => 'BMD-005', 'barcode' => '8999999010058', 'unit' => 'PC', 'selling_price' => 3000, 'cost_ratio' => 0.70, 'stock' => 60, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Saori Saus Tiram 135ml', 'sku' => 'BMD-006', 'barcode' => '8999999010065', 'unit' => 'PC', 'selling_price' => 11000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6],

            // Perawatan diri
            ['category' => 'PRW', 'name' => 'Sabun Lifebuoy Total 10 85g', 'sku' => 'PRW-001', 'barcode' => '8999999020018', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 16],
            ['category' => 'PRW', 'name' => 'Sampo Clear Men Cool Sport 70ml', 'sku' => 'PRW-002', 'barcode' => '8999999020025', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.74, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'PRW', 'name' => 'Pasta Gigi Pepsodent 75g', 'sku' => 'PRW-003', 'barcode' => '8999999020032', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.73, 'stock' => 42, 'minimum_stock' => 10],
            ['category' => 'PRW', 'name' => 'Sabun Cuci Muka Biore 100g', 'sku' => 'PRW-004', 'barcode' => '8999999020049', 'unit' => 'PC', 'selling_price' => 22000, 'cost_ratio' => 0.75, 'stock' => 20, 'minimum_stock' => 5],

            // Rumah tangga
            ['category' => 'RTG', 'name' => 'Deterjen Rinso Anti Noda 800g', 'sku' => 'RTG-001', 'barcode' => '8999999030015', 'unit' => 'PC', 'selling_price' => 28000, 'cost_ratio' => 0.80, 'stock' => 22, 'minimum_stock' => 6],
            ['category' => 'RTG', 'name' => 'Pewangi Downy Mystique 900ml', 'sku' => 'RTG-002', 'barcode' => '8999999030022', 'unit' => 'PC', 'selling_price' => 35000, 'cost_ratio' => 0.78, 'stock' => 16, 'minimum_stock' => 4],
            ['category' => 'RTG', 'name' => 'Tissue Paseo Soft 180 sheet', 'sku' => 'RTG-003', 'barcode' => '8999999030039', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 35, 'minimum_stock' => 8],
            ['category' => 'RTG', 'name' => 'Sabun Cuci Piring Sunlight 755ml', 'sku' => 'RTG-004', 'barcode' => '8999999030046', 'unit' => 'PC', 'selling_price' => 18000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6],
        ];
    }
}
