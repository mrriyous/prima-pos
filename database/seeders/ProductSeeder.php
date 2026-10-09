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
use App\Services\Catalog\ProductPricingService;
use App\Services\Catalog\ProductUnitService;
use App\Services\Inventory\StockReceivingService;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductSeeder extends Seeder
{
    private const CATEGORY_NUMBERS = ['MKN' => 1, 'MNM' => 2, 'SNK' => 3, 'SMB' => 4, 'BMD' => 5, 'PRW' => 6, 'RTG' => 7];

    private ?int $locationId = null;

    /**
     * Seed 150 produk retail Indonesia. Produk yang dibeli per dus, renceng, atau bal
     * punya satuan itu, dan satuan yang harga jualnya berbeda punya harga promo,
     * harga terjadwal, atau harga lokasi selain harga utama.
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
        $this->locationId = $location?->id;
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
                'name' => $item['unit_name'] ?? ($item['unit'] === 'PC' ? 'Piece' : str($item['unit'])->ucfirst()->toString()),
                'abbreviation' => $item['unit'],
                'price' => $selling,
                'price_wholesale' => $this->wholesale($selling),
            ];
            $existing = Product::query()->where('sku', $item['sku'])->first();

            if ($existing instanceof Product) {
                app(ProductCatalogService::class)->update($existing, $data);
                $this->syncUnits($existing, $base, $item, $admin);

                continue;
            }

            $product = app(ProductCatalogService::class)->create([
                ...$data,
                'unit_name' => $base['name'],
                'unit_abbreviation' => $base['abbreviation'],
                'price' => $base['price'],
                'price_wholesale' => $base['price_wholesale'],
                'barcode' => $item['barcode'],
            ]);
            $this->syncUnits($product, $base, $item, $admin);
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
     * Brings the product's units, barcodes, and extra prices to the seed definition.
     * The services only write what differs, so re-running the seeder adds no rows.
     *
     * @param  array{name: string, abbreviation: string, price: int, price_wholesale: int}  $base
     * @param  array{barcode: string, prices?: list<array{kind: string, amount: int, reason: string}>, additional_units?: list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase?: bool, prices?: list<array{kind: string, amount: int, reason: string}>}>}  $item
     */
    private function syncUnits(Product $product, array $base, array $item, User $admin): void
    {
        $units = app(ProductUnitService::class);
        $additional = $item['additional_units'] ?? [];
        $purchaseIndex = null;
        foreach ($additional as $index => $definition) {
            if ($definition['purchase'] ?? false) {
                $purchaseIndex = $index;
            }
        }
        if ($additional !== [] && $purchaseIndex === null) {
            $purchaseIndex = array_key_last($additional);
        }

        $baseUnit = $product->units()->where('is_base_unit', true)->firstOrFail();
        $units->update($baseUnit, [...$base, 'is_default_sale_unit' => true, 'is_default_purchase_unit' => $additional === []]);
        $this->ensureBarcode($baseUnit, $item['barcode']);
        $this->ensurePrices($baseUnit, $item['prices'] ?? [], $admin);

        foreach ($additional as $index => $definition) {
            $data = [
                'name' => $definition['name'],
                'abbreviation' => $definition['abbreviation'],
                'conversion_quantity' => $definition['conversion_quantity'],
                'price' => $definition['price'],
                'price_wholesale' => $this->wholesale($definition['price']),
                'barcode' => $definition['barcode'],
                'is_default_purchase_unit' => $index === $purchaseIndex,
            ];
            $unit = $product->units()->where('abbreviation', $definition['abbreviation'])->first();
            $unit = $unit instanceof ProductUnit ? $units->update($unit, $data) : $units->create($product, $data);
            $this->ensureBarcode($unit, $definition['barcode']);
            $this->ensurePrices($unit, $definition['prices'] ?? [], $admin);
        }
    }

    /**
     * A promo is a temporary all-location price, a scheduled price replaces the main
     * price later, and a location price applies only at the seeded store. Matching
     * on the reason keeps a second seed from opening another period.
     *
     * @param  list<array{kind: string, amount: int, reason: string}>  $prices
     */
    private function ensurePrices(ProductUnit $unit, array $prices, User $admin): void
    {
        foreach ($prices as $price) {
            if ($unit->prices()->where('change_reason', $price['reason'])->exists()) {
                continue;
            }

            $locationId = null;
            $main = false;
            $endsAt = null;
            $startsAt = match ($price['kind']) {
                'promo' => now(),
                'scheduled' => now()->addDays(30),
                'location' => now(),
                default => throw new RuntimeException("Jenis harga contoh tidak dikenal: {$price['kind']}."),
            };

            if ($price['kind'] === 'promo') {
                $endsAt = now()->addDays(7);
            } elseif ($price['kind'] === 'scheduled') {
                $main = true;
            } elseif ($this->locationId === null) {
                throw new RuntimeException('Harga lokasi contoh membutuhkan lokasi aktif.');
            } else {
                $locationId = $this->locationId;
            }

            app(ProductPricingService::class)->change(
                $unit,
                (float) $price['amount'],
                (float) $this->wholesale($price['amount']),
                $locationId,
                $startsAt,
                $endsAt,
                $price['reason'],
                $admin,
                $main,
            );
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

    /** Sample grosir price: 5% below retail, rounded down to Rp100. */
    private function wholesale(int $price): int
    {
        return (int) (floor($price * 0.95 / 100) * 100);
    }

    /** @return array{kind: string, amount: int, reason: string} */
    private function promo(int $amount): array
    {
        return ['kind' => 'promo', 'amount' => $amount, 'reason' => 'Promo mingguan'];
    }

    /** @return array{kind: string, amount: int, reason: string} */
    private function scheduled(int $amount): array
    {
        return ['kind' => 'scheduled', 'amount' => $amount, 'reason' => 'Penyesuaian harga'];
    }

    /** @return array{kind: string, amount: int, reason: string} */
    private function locationPrice(int $amount): array
    {
        return ['kind' => 'location', 'amount' => $amount, 'reason' => 'Harga lokasi'];
    }

    /**
     * @param  list<array{kind: string, amount: int, reason: string}>  $prices
     * @return array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase: bool, prices: list<array{kind: string, amount: int, reason: string}>}
     */
    private function pack(string $name, string $abbreviation, int $quantity, int $price, string $barcode, array $prices = [], bool $purchase = false): array
    {
        return [
            'name' => $name,
            'abbreviation' => $abbreviation,
            'conversion_quantity' => $quantity,
            'price' => $price,
            'barcode' => $barcode,
            'purchase' => $purchase,
            'prices' => $prices,
        ];
    }

    /**
     * Compact row for the wider catalog. Barcodes derive from the SKU under the
     * 8997 prefix, which no hand-picked row uses, so they can never collide.
     *
     * @param  list<array{kind: string, amount: int, reason: string}>  $prices
     * @param  list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase: bool, prices: list<array{kind: string, amount: int, reason: string}>}>  $units
     * @return array{category: string, name: string, sku: string, barcode: string, unit: string, selling_price: int, cost_ratio: float, stock: int, minimum_stock: int, prices: list<array{kind: string, amount: int, reason: string}>, additional_units: list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase: bool, prices: list<array{kind: string, amount: int, reason: string}>}>}
     */
    private function item(string $category, int $number, string $name, int $price, float $costRatio, int $stock, int $minimum, array $prices = [], array $units = []): array
    {
        return [
            'category' => $category,
            'name' => $name,
            'sku' => sprintf('%s-%03d', $category, $number),
            'barcode' => $this->catalogBarcode($category, $number),
            'unit' => 'PC',
            'selling_price' => $price,
            'cost_ratio' => $costRatio,
            'stock' => $stock,
            'minimum_stock' => $minimum,
            'prices' => $prices,
            'additional_units' => $units,
        ];
    }

    /** @return array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase: bool, prices: list<array{kind: string, amount: int, reason: string}>} */
    private function purchasePack(string $category, int $number, string $name, string $abbreviation, int $quantity, int $price): array
    {
        return $this->pack($name, $abbreviation, $quantity, $price, $this->catalogBarcode($category, $number, $quantity), purchase: true);
    }

    private function catalogBarcode(string $category, int $number, int $packQuantity = 0): string
    {
        return sprintf('8997%02d%03d%04d', self::CATEGORY_NUMBERS[$category], $number, $packQuantity);
    }

    /**
     * Stock is the base unit. A larger pack's price is below piece × isi, and its
     * barcode is its own so the cashier can scan the carton or the sachet.
     *
     * @return list<array{
     *     category: string,
     *     name: string,
     *     sku: string,
     *     barcode: string,
     *     unit: string,
     *     unit_name?: string,
     *     selling_price: int,
     *     cost_ratio: float,
     *     stock: int,
     *     minimum_stock: int,
     *     prices?: list<array{kind: string, amount: int, reason: string}>,
     *     additional_units?: list<array{name: string, abbreviation: string, conversion_quantity: int, price: int, barcode: string, purchase?: bool, prices?: list<array{kind: string, amount: int, reason: string}>}>
     * }>
     */
    private function products(): array
    {
        return [
            // Makanan instan
            ['category' => 'MKN', 'name' => 'Indomie Goreng 85g', 'sku' => 'MKN-001', 'barcode' => '8996001301055', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 120, 'minimum_stock' => 24, 'prices' => [$this->promo(3000), $this->scheduled(3700)], 'additional_units' => [
                $this->pack('Pack', 'PACK', 5, 16500, '9901001000005', [$this->promo(15000)]),
                $this->pack('Dus', 'DUS', 40, 132000, '8996001391056', [$this->locationPrice(128000)], purchase: true),
            ]],
            ['category' => 'MKN', 'name' => 'Indomie Soto Mie 70g', 'sku' => 'MKN-002', 'barcode' => '8996001300010', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 96, 'minimum_stock' => 24, 'prices' => [$this->promo(3200)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 40, 132000, '9901002000040', [$this->locationPrice(128000)], purchase: true),
            ]],
            ['category' => 'MKN', 'name' => 'Mie Sedaap Goreng 90g', 'sku' => 'MKN-003', 'barcode' => '8998866100315', 'unit' => 'PC', 'selling_price' => 3400, 'cost_ratio' => 0.78, 'stock' => 88, 'minimum_stock' => 24, 'prices' => [$this->scheduled(3600)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 40, 128000, '9901003000040', [$this->locationPrice(124000)], purchase: true),
            ]],
            ['category' => 'MKN', 'name' => 'Pop Mie Ayam 75g', 'sku' => 'MKN-004', 'barcode' => '8996001302519', 'unit' => 'PC', 'selling_price' => 5500, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12, 'prices' => [$this->promo(5000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 62000, '9901004000012', [$this->locationPrice(60000)], purchase: true),
            ]],
            ['category' => 'MKN', 'name' => 'Sarimi Isi 2 Ayam Bawang', 'sku' => 'MKN-005', 'barcode' => '8998866101022', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.77, 'stock' => 60, 'minimum_stock' => 12, 'prices' => [$this->scheduled(4800)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 40, 168000, '9901005000040', [$this->locationPrice(164000)], purchase: true),
            ]],
            $this->item('MKN', 6, 'Indomie Ayam Bawang 69g', 3300, 0.78, 96, 24, units: [$this->purchasePack('MKN', 6, 'Dus', 'DUS', 40, 125000)]),
            $this->item('MKN', 7, 'Indomie Kari Ayam 72g', 3500, 0.78, 80, 24, units: [$this->purchasePack('MKN', 7, 'Dus', 'DUS', 40, 132000)]),
            $this->item('MKN', 8, 'Indomie Rendang 91g', 3800, 0.78, 72, 24, [$this->promo(3500)]),
            $this->item('MKN', 9, 'Mie Sedaap Soto 75g', 3200, 0.78, 84, 24, units: [$this->purchasePack('MKN', 9, 'Dus', 'DUS', 40, 120000)]),
            $this->item('MKN', 10, 'Mie Sedaap Kari Spesial 80g', 3400, 0.78, 60, 18),
            $this->item('MKN', 11, 'Supermi Ayam Bawang 70g', 3000, 0.78, 60, 18),
            $this->item('MKN', 12, 'Pop Mie Baso 75g', 5500, 0.76, 36, 12),
            $this->item('MKN', 13, 'Lemonilo Mie Goreng 70g', 6000, 0.74, 30, 8, [$this->promo(5500)]),
            $this->item('MKN', 14, 'Indomie Goreng Jumbo 129g', 4500, 0.78, 60, 18, units: [$this->purchasePack('MKN', 14, 'Dus', 'DUS', 24, 102000)]),
            $this->item('MKN', 15, 'Bihun Jagung Padamu 175g', 7500, 0.75, 24, 6),
            $this->item('MKN', 16, 'Sarden ABC Saus Tomat 155g', 11000, 0.80, 30, 8),
            $this->item('MKN', 17, 'Kornet Pronas 198g', 24000, 0.80, 18, 4),
            $this->item('MKN', 18, 'Sosis So Nice Ayam 20g', 2000, 0.72, 80, 20),
            $this->item('MKN', 19, 'Bubur Instan SUN Beras Merah 120g', 14500, 0.78, 20, 5),
            $this->item('MKN', 20, 'Energen Cokelat 30g', 2000, 0.72, 90, 24, units: [$this->purchasePack('MKN', 20, 'Renceng', 'RCG', 10, 18500)]),

            // Minuman
            ['category' => 'MNM', 'name' => 'Aqua 600ml', 'sku' => 'MNM-001', 'barcode' => '8886008101053', 'unit' => 'PC', 'selling_price' => 4000, 'cost_ratio' => 0.72, 'stock' => 144, 'minimum_stock' => 36, 'prices' => [$this->promo(3500), $this->scheduled(4500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 90000, '8886008191054', [$this->locationPrice(86000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Le Minerale 600ml', 'sku' => 'MNM-002', 'barcode' => '8996007100264', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.70, 'stock' => 120, 'minimum_stock' => 36, 'prices' => [$this->promo(3000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 78000, '9902002000024', [$this->locationPrice(75000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Teh Botol Sosro 450ml', 'sku' => 'MNM-003', 'barcode' => '8991002101054', 'unit' => 'PC', 'selling_price' => 6000, 'cost_ratio' => 0.74, 'stock' => 64, 'minimum_stock' => 16, 'prices' => [$this->promo(5500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 68000, '8991002191055', [$this->locationPrice(65000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Ultra Milk Cokelat 250ml', 'sku' => 'MNM-004', 'barcode' => '8998009010015', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12, 'prices' => [$this->scheduled(7500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 160000, '9902004000024', [$this->locationPrice(155000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Indomilk Kids Stroberi 115ml', 'sku' => 'MNM-005', 'barcode' => '8992753722013', 'unit' => 'PC', 'selling_price' => 3500, 'cost_ratio' => 0.75, 'stock' => 56, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Pocari Sweat 500ml', 'sku' => 'MNM-006', 'barcode' => '8991002105014', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10, 'prices' => [$this->promo(8000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 192000, '9902006000024', [$this->locationPrice(188000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Fruit Tea Apple 350ml', 'sku' => 'MNM-007', 'barcode' => '8991002103508', 'unit' => 'PC', 'selling_price' => 5500, 'cost_ratio' => 0.74, 'stock' => 52, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Coca-Cola Kaleng 320ml', 'sku' => 'MNM-008', 'barcode' => '8992761111014', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 60, 'minimum_stock' => 12, 'prices' => [$this->promo(7500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 180000, '9902008000024', [$this->locationPrice(176000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Sprite Kaleng 320ml', 'sku' => 'MNM-009', 'barcode' => '8992761112011', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 54, 'minimum_stock' => 12, 'prices' => [$this->scheduled(8500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 24, 180000, '9902009000024', [$this->locationPrice(176000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Floridina Orange 350ml', 'sku' => 'MNM-010', 'barcode' => '8998866201012', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 18],
            ['category' => 'MNM', 'name' => 'Good Day Cappuccino 20g', 'sku' => 'MNM-011', 'barcode' => '8996001320010', 'unit' => 'PC', 'selling_price' => 2000, 'cost_ratio' => 0.70, 'stock' => 100, 'minimum_stock' => 24, 'prices' => [$this->promo(1800)], 'additional_units' => [
                $this->pack('Renceng', 'RCG', 10, 18000, '9902011000010', [$this->promo(16000)]),
                $this->pack('Bal', 'BAL', 100, 160000, '9902011000100', [$this->locationPrice(155000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Kopi Kapal Api Special Mix 25g', 'sku' => 'MNM-012', 'barcode' => '8996001303011', 'unit' => 'PC', 'selling_price' => 1500, 'cost_ratio' => 0.68, 'stock' => 150, 'minimum_stock' => 36, 'prices' => [$this->promo(1200)], 'additional_units' => [
                $this->pack('Renceng', 'RCG', 10, 14000, '9902012000010', [$this->promo(12000)]),
                $this->pack('Bal', 'BAL', 100, 120000, '9902012000100', [$this->locationPrice(115000)], purchase: true),
            ]],
            ['category' => 'MNM', 'name' => 'Torabika Creamy Latte 25g', 'sku' => 'MNM-013', 'barcode' => '8996001321017', 'unit' => 'PC', 'selling_price' => 2500, 'cost_ratio' => 0.70, 'stock' => 90, 'minimum_stock' => 24, 'prices' => [$this->scheduled(2800)], 'additional_units' => [
                $this->pack('Renceng', 'RCG', 10, 23000, '9902013000010', [$this->locationPrice(22000)], purchase: true),
            ]],
            $this->item('MNM', 14, 'Aqua 1500ml', 7000, 0.72, 48, 12, units: [$this->purchasePack('MNM', 14, 'Dus', 'DUS', 12, 78000)]),
            $this->item('MNM', 15, 'Le Minerale 1500ml', 6500, 0.70, 48, 12),
            $this->item('MNM', 16, 'Club 600ml', 3000, 0.70, 60, 18),
            $this->item('MNM', 17, 'Teh Pucuk Harum 350ml', 4000, 0.72, 96, 24, [$this->promo(3500)], [$this->purchasePack('MNM', 17, 'Dus', 'DUS', 24, 88000)]),
            $this->item('MNM', 18, 'Frestea Melati 500ml', 5000, 0.73, 48, 12),
            $this->item('MNM', 19, 'Nu Green Tea Honey 450ml', 6500, 0.74, 36, 12),
            $this->item('MNM', 20, 'Mizone Lychee Lemon 500ml', 6500, 0.74, 36, 12),
            $this->item('MNM', 21, 'Yakult (isi 5)', 11500, 0.80, 20, 5),
            $this->item('MNM', 22, 'Bear Brand 189ml', 11000, 0.80, 48, 12, units: [$this->purchasePack('MNM', 22, 'Dus', 'DUS', 30, 312000)]),
            $this->item('MNM', 23, 'Frisian Flag Cokelat 225ml', 6500, 0.76, 40, 12),
            $this->item('MNM', 24, 'Cimory Yogurt Strawberry 250ml', 9500, 0.78, 24, 6),
            $this->item('MNM', 25, 'Kratingdaeng 150ml', 7000, 0.75, 40, 10),
            $this->item('MNM', 26, 'Extra Joss 4g', 1500, 0.68, 120, 30, units: [$this->purchasePack('MNM', 26, 'Renceng', 'RCG', 12, 16500)]),
            $this->item('MNM', 27, 'Nescafe Classic 2g', 1000, 0.65, 100, 30),
            $this->item('MNM', 28, 'ABC Kopi Susu 31g', 1500, 0.68, 100, 30, units: [$this->purchasePack('MNM', 28, 'Renceng', 'RCG', 10, 14000)]),
            $this->item('MNM', 29, 'Sariwangi Teh Celup (isi 25)', 7500, 0.76, 30, 8),
            $this->item('MNM', 30, 'Milo Activ-Go 22g', 2500, 0.72, 80, 20, units: [$this->purchasePack('MNM', 30, 'Renceng', 'RCG', 10, 23500)]),

            // Snack
            ['category' => 'SNK', 'name' => 'Chitato Sapi Panggang 68g', 'sku' => 'SNK-001', 'barcode' => '8998866400683', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 42, 'minimum_stock' => 10, 'prices' => [$this->promo(10000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 8, 90000, '9903001000008', [$this->locationPrice(88000)], purchase: true),
            ]],
            ['category' => 'SNK', 'name' => 'Qtela Singkong Original 60g', 'sku' => 'SNK-002', 'barcode' => '8998866400607', 'unit' => 'PC', 'selling_price' => 10000, 'cost_ratio' => 0.75, 'stock' => 38, 'minimum_stock' => 10, 'prices' => [$this->scheduled(11000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 8, 76000, '9903002000008', [$this->locationPrice(74000)], purchase: true),
            ]],
            ['category' => 'SNK', 'name' => 'Taro Net Seaweed 32g', 'sku' => 'SNK-003', 'barcode' => '8998866400324', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 55, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Biskuat Cokelat 120g', 'sku' => 'SNK-004', 'barcode' => '8996001321201', 'unit' => 'PC', 'selling_price' => 9000, 'cost_ratio' => 0.75, 'stock' => 44, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Roma Kelapa 300g', 'sku' => 'SNK-005', 'barcode' => '8996001323007', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.76, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'SNK', 'name' => 'Better Sandwich Biscuit 112g', 'sku' => 'SNK-006', 'barcode' => '8996001321126', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Nextar Brownies Soft 42g', 'sku' => 'SNK-007', 'barcode' => '8996001320420', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.73, 'stock' => 66, 'minimum_stock' => 16],
            ['category' => 'SNK', 'name' => 'Good Time Cookies Choco Chip 72g', 'sku' => 'SNK-008', 'barcode' => '8996001320721', 'unit' => 'PC', 'selling_price' => 8000, 'cost_ratio' => 0.75, 'stock' => 36, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Gery Saluut Malkist 110g', 'sku' => 'SNK-009', 'barcode' => '8996001321108', 'unit' => 'PC', 'selling_price' => 7500, 'cost_ratio' => 0.74, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Kacang Garuda Roasted 100g', 'sku' => 'SNK-010', 'barcode' => '8996001321009', 'unit' => 'PC', 'selling_price' => 11000, 'cost_ratio' => 0.76, 'stock' => 28, 'minimum_stock' => 8],
            $this->item('SNK', 11, 'Chitato Keju Supreme 68g', 12000, 0.76, 30, 8),
            $this->item('SNK', 12, "Lay's Rumput Laut 68g", 12000, 0.76, 28, 8),
            $this->item('SNK', 13, 'Cheetos Jagung Bakar 40g', 6000, 0.74, 40, 10),
            $this->item('SNK', 14, 'Oreo Original 133g', 9500, 0.75, 36, 10, [$this->promo(8500)]),
            $this->item('SNK', 15, 'Tango Wafer Cokelat 176g', 11000, 0.76, 30, 8),
            $this->item('SNK', 16, 'Beng-Beng 20g', 2500, 0.72, 96, 24, units: [$this->purchasePack('SNK', 16, 'Box', 'BOX', 20, 46000)]),
            $this->item('SNK', 17, 'SilverQueen Almond 58g', 16000, 0.78, 24, 6),
            $this->item('SNK', 18, 'Kit Kat 4 Fingers 35g', 9000, 0.77, 30, 8),
            $this->item('SNK', 19, 'Pocky Chocolate 45g', 9500, 0.77, 28, 8),
            $this->item('SNK', 20, 'Roma Malkist Abon 105g', 8000, 0.75, 32, 8),
            $this->item('SNK', 21, 'Sari Roti Tawar Kupas', 15000, 0.80, 12, 4),
            $this->item('SNK', 22, 'Sari Roti Sandwich Cokelat', 6000, 0.78, 20, 6),
            $this->item('SNK', 23, 'Kusuka Keripik Singkong 60g', 6500, 0.74, 36, 10),
            $this->item('SNK', 24, 'Potabee BBQ 68g', 11500, 0.76, 24, 6),
            $this->item('SNK', 25, 'Momogi Jagung Bakar 6g', 1000, 0.65, 120, 30, units: [$this->purchasePack('SNK', 25, 'Renceng', 'RCG', 10, 9000)]),
            $this->item('SNK', 26, 'Tic Tac Rasa Ayam 100g', 9000, 0.75, 30, 8),
            $this->item('SNK', 27, 'Dua Kelinci Kacang Atom 105g', 8000, 0.75, 30, 8),
            $this->item('SNK', 28, 'Nissin Wafer Cokelat 150g', 13000, 0.77, 24, 6),
            $this->item('SNK', 29, 'Khong Guan Assorted Mini 300g', 32000, 0.80, 12, 3, [$this->scheduled(34000)]),
            $this->item('SNK', 30, 'Marie Regal 230g', 18000, 0.79, 18, 4),

            // Sembako
            ['category' => 'SMB', 'name' => 'Minyak Goreng Bimoli 1L', 'sku' => 'SMB-001', 'barcode' => '8999999001001', 'unit' => 'PC', 'selling_price' => 22000, 'cost_ratio' => 0.88, 'stock' => 36, 'minimum_stock' => 8, 'prices' => [$this->scheduled(24000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 6, 126000, '9904001000006', [$this->locationPrice(122000)], purchase: true),
            ]],
            ['category' => 'SMB', 'name' => 'Minyak Goreng Filma 2L', 'sku' => 'SMB-002', 'barcode' => '8999999002008', 'unit' => 'PC', 'selling_price' => 42000, 'cost_ratio' => 0.88, 'stock' => 24, 'minimum_stock' => 6, 'prices' => [$this->scheduled(45000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 6, 240000, '9904002000006', [$this->locationPrice(235000)], purchase: true),
            ]],
            ['category' => 'SMB', 'name' => 'Gula Pasir Gulaku 1kg', 'sku' => 'SMB-003', 'barcode' => '8999999003005', 'unit' => 'PC', 'selling_price' => 17500, 'cost_ratio' => 0.90, 'stock' => 40, 'minimum_stock' => 10, 'prices' => [$this->scheduled(18500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 10, 170000, '9904003000010', [$this->locationPrice(165000)], purchase: true),
            ]],
            ['category' => 'SMB', 'name' => 'Beras Ramos Premium 5kg', 'sku' => 'SMB-004', 'barcode' => '8999999004002', 'unit' => 'PC', 'selling_price' => 78000, 'cost_ratio' => 0.92, 'stock' => 18, 'minimum_stock' => 4, 'prices' => [$this->scheduled(82000)]],
            ['category' => 'SMB', 'name' => 'Tepung Terigu Segitiga Biru 1kg', 'sku' => 'SMB-005', 'barcode' => '8999999005009', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.85, 'stock' => 32, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Mentega Blue Band 200g', 'sku' => 'SMB-006', 'barcode' => '8999999006006', 'unit' => 'PC', 'selling_price' => 15000, 'cost_ratio' => 0.80, 'stock' => 26, 'minimum_stock' => 6],
            ['category' => 'SMB', 'name' => 'Susu Kental Manis Frisian Flag 370g', 'sku' => 'SMB-007', 'barcode' => '8999999007003', 'unit' => 'PC', 'selling_price' => 14000, 'cost_ratio' => 0.82, 'stock' => 34, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Telur Ayam Negeri (tray 30 butir)', 'sku' => 'SMB-008', 'barcode' => '8999999008000', 'unit' => 'tray', 'selling_price' => 62000, 'cost_ratio' => 0.88, 'stock' => 12, 'minimum_stock' => 3, 'prices' => [$this->scheduled(65000)]],
            $this->item('SMB', 9, 'Beras Sania Premium 5kg', 76000, 0.92, 16, 4, [$this->scheduled(80000)]),
            $this->item('SMB', 10, 'Minyak Goreng Sania 2L', 40000, 0.88, 20, 5),
            $this->item('SMB', 11, 'Minyak Goreng Tropical 1L', 21000, 0.88, 30, 8),
            $this->item('SMB', 12, 'Gula Pasir Rose Brand 1kg', 17000, 0.90, 36, 10),
            $this->item('SMB', 13, 'Tepung Beras Rose Brand 500g', 9000, 0.82, 30, 8),
            $this->item('SMB', 14, 'Tepung Tapioka Rose Brand 500g', 8500, 0.82, 30, 8),
            $this->item('SMB', 15, 'Margarin Palmia 200g', 9000, 0.80, 30, 8),
            $this->item('SMB', 16, 'Susu Kental Manis Indomilk Putih 370g', 13500, 0.82, 30, 8),
            $this->item('SMB', 17, 'Susu Bubuk Dancow Fortigro 400g', 52000, 0.85, 15, 4, [$this->scheduled(54000)]),
            $this->item('SMB', 18, 'Garam Refina 500g', 6500, 0.75, 40, 10),
            $this->item('SMB', 19, 'Kacang Hijau 500g', 13000, 0.82, 20, 5),
            $this->item('SMB', 20, 'Mie Telur Cap 3 Ayam 200g', 7500, 0.78, 30, 8),

            // Bumbu dapur
            ['category' => 'BMD', 'name' => 'Kecap Manis Bango 135ml', 'sku' => 'BMD-001', 'barcode' => '8999999010010', 'unit' => 'PC', 'selling_price' => 10000, 'cost_ratio' => 0.78, 'stock' => 40, 'minimum_stock' => 10, 'prices' => [$this->promo(9000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 110000, '9905001000012', [$this->locationPrice(108000)], purchase: true),
            ]],
            ['category' => 'BMD', 'name' => 'Saus Sambal ABC 135ml', 'sku' => 'BMD-002', 'barcode' => '8999999010027', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.76, 'stock' => 45, 'minimum_stock' => 10],
            ['category' => 'BMD', 'name' => 'Masako Ayam 9g (isi 10)', 'sku' => 'BMD-003', 'barcode' => '8999999010034', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12, 'prices' => [$this->promo(6500)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 78000, '9905003000012', [$this->locationPrice(75000)], purchase: true),
            ]],
            ['category' => 'BMD', 'name' => 'Royco Ayam 9g (isi 10)', 'sku' => 'BMD-004', 'barcode' => '8999999010041', 'unit' => 'PC', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Garam Dolpin 250g', 'sku' => 'BMD-005', 'barcode' => '8999999010058', 'unit' => 'PC', 'selling_price' => 3000, 'cost_ratio' => 0.70, 'stock' => 60, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Saori Saus Tiram 135ml', 'sku' => 'BMD-006', 'barcode' => '8999999010065', 'unit' => 'PC', 'selling_price' => 11000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6],
            $this->item('BMD', 7, 'Kecap Manis ABC 135ml', 9500, 0.78, 40, 10),
            $this->item('BMD', 8, 'Saus Tomat Del Monte 140ml', 8000, 0.76, 30, 8),
            $this->item('BMD', 9, 'Sambal Indofood Pedas 135ml', 9000, 0.76, 30, 8),
            $this->item('BMD', 10, 'Royco Sapi 9g (isi 10)', 7000, 0.74, 40, 10),
            $this->item('BMD', 11, 'Ajinomoto MSG 100g', 7500, 0.76, 40, 10),
            $this->item('BMD', 12, 'Merica Bubuk Ladaku 4g', 1000, 0.65, 100, 24, units: [$this->purchasePack('BMD', 12, 'Renceng', 'RCG', 12, 11000)]),
            $this->item('BMD', 13, 'Ketumbar Bubuk Desaku 8g', 1000, 0.65, 80, 24),
            $this->item('BMD', 14, 'Bumbu Nasi Goreng Indofood 20g', 2500, 0.72, 60, 16),
            $this->item('BMD', 15, 'Bumbu Bamboe Rendang 36g', 6000, 0.75, 30, 8),
            $this->item('BMD', 16, 'Santan Kara 65ml', 3500, 0.74, 60, 16, units: [$this->purchasePack('BMD', 16, 'Dus', 'DUS', 36, 117000)]),
            $this->item('BMD', 17, 'Kecap Asin ABC 133ml', 7500, 0.75, 24, 6),
            $this->item('BMD', 18, 'Cuka Dixi 150ml', 5000, 0.72, 24, 6),
            $this->item('BMD', 19, 'Terasi Udang ABC 4g', 1000, 0.65, 60, 16),
            $this->item('BMD', 20, 'Gula Merah Batok 500g', 12000, 0.82, 20, 5),

            // Perawatan diri
            ['category' => 'PRW', 'name' => 'Sabun Lifebuoy Total 10 85g', 'sku' => 'PRW-001', 'barcode' => '8999999020018', 'unit' => 'PC', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 16, 'prices' => [$this->promo(4000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 50000, '9906001000012', [$this->locationPrice(48000)], purchase: true),
            ]],
            ['category' => 'PRW', 'name' => 'Sampo Clear Men Cool Sport 70ml', 'sku' => 'PRW-002', 'barcode' => '8999999020025', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.74, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'PRW', 'name' => 'Pasta Gigi Pepsodent 75g', 'sku' => 'PRW-003', 'barcode' => '8999999020032', 'unit' => 'PC', 'selling_price' => 8500, 'cost_ratio' => 0.73, 'stock' => 42, 'minimum_stock' => 10],
            ['category' => 'PRW', 'name' => 'Sabun Cuci Muka Biore 100g', 'sku' => 'PRW-004', 'barcode' => '8999999020049', 'unit' => 'PC', 'selling_price' => 22000, 'cost_ratio' => 0.75, 'stock' => 20, 'minimum_stock' => 5],
            $this->item('PRW', 5, 'Sabun Lux Soft Touch 85g', 4500, 0.72, 60, 16),
            $this->item('PRW', 6, 'Sabun Cair Dettol Original 410ml', 32000, 0.78, 12, 4, [$this->promo(29000)]),
            $this->item('PRW', 7, 'Sampo Sunsilk Black Shine 70ml', 12000, 0.74, 30, 8),
            $this->item('PRW', 8, 'Sampo Pantene Anti Ketombe 70ml', 13500, 0.75, 24, 6),
            $this->item('PRW', 9, 'Sikat Gigi Formula Medium', 9000, 0.72, 36, 10),
            $this->item('PRW', 10, 'Pasta Gigi Close Up 65g', 9500, 0.73, 30, 8),
            $this->item('PRW', 11, 'Deodoran Rexona Men 45ml', 18000, 0.76, 18, 5),
            $this->item('PRW', 12, 'Bedak Marks Venus 50g', 9000, 0.74, 20, 5),
            $this->item('PRW', 13, 'Pembalut Charm Extra Maxi Wing (isi 8)', 13000, 0.78, 24, 6),
            $this->item('PRW', 14, 'Popok MamyPoko Pants M (isi 20)', 72000, 0.86, 10, 3, [$this->scheduled(75000)]),
            $this->item('PRW', 15, 'Minyak Kayu Putih Cap Lang 60ml', 22000, 0.80, 18, 5),

            // Rumah tangga
            ['category' => 'RTG', 'name' => 'Deterjen Rinso Anti Noda 800g', 'sku' => 'RTG-001', 'barcode' => '8999999030015', 'unit' => 'PC', 'selling_price' => 28000, 'cost_ratio' => 0.80, 'stock' => 22, 'minimum_stock' => 6, 'prices' => [$this->scheduled(30000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 6, 160000, '9907001000006', [$this->locationPrice(156000)], purchase: true),
            ]],
            ['category' => 'RTG', 'name' => 'Pewangi Downy Mystique 900ml', 'sku' => 'RTG-002', 'barcode' => '8999999030022', 'unit' => 'PC', 'selling_price' => 35000, 'cost_ratio' => 0.78, 'stock' => 16, 'minimum_stock' => 4],
            ['category' => 'RTG', 'name' => 'Tissue Paseo Soft 180 sheet', 'sku' => 'RTG-003', 'barcode' => '8999999030039', 'unit' => 'PC', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 35, 'minimum_stock' => 8],
            ['category' => 'RTG', 'name' => 'Sabun Cuci Piring Sunlight 755ml', 'sku' => 'RTG-004', 'barcode' => '8999999030046', 'unit' => 'PC', 'selling_price' => 18000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6, 'prices' => [$this->promo(16000)], 'additional_units' => [
                $this->pack('Dus', 'DUS', 12, 200000, '9907004000012', [$this->locationPrice(195000)], purchase: true),
            ]],
            $this->item('RTG', 5, 'Pembersih Lantai So Klin 800ml', 14000, 0.78, 20, 6),
            $this->item('RTG', 6, 'Pembersih Lantai Wipol 780ml', 16000, 0.78, 18, 5),
            $this->item('RTG', 7, 'Pemutih Bayclin 500ml', 9500, 0.76, 20, 6),
            $this->item('RTG', 8, 'Deterjen Attack Easy 800g', 25000, 0.80, 20, 5, [$this->promo(22000)]),
            $this->item('RTG', 9, 'Sabun Cuci Piring Mama Lemon 780ml', 15000, 0.77, 24, 6),
            $this->item('RTG', 10, 'Obat Nyamuk Baygon Bakar', 8000, 0.75, 24, 6),
            $this->item('RTG', 11, 'Hit Aerosol 600ml', 38000, 0.80, 10, 3),
            $this->item('RTG', 12, 'Kantong Plastik Hitam Sedang', 8000, 0.70, 30, 8),
            $this->item('RTG', 13, 'Baterai ABC AA (isi 2)', 9000, 0.74, 30, 8),
            $this->item('RTG', 14, 'Korek Api Tokai', 3000, 0.66, 60, 16),
            $this->item('RTG', 15, 'Spons Cuci Piring Scotch-Brite', 5000, 0.72, 30, 8),
        ];
    }
}
