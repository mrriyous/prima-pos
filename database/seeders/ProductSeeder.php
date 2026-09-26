<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Seed 50 produk retail Indonesia (minimarket / warung) dengan kategori, harga IDR, dan stok.
     * Mengandalkan event Product::created untuk satuan, barcode, harga, dan saldo inventori.
     */
    public function run(): void
    {
        $categories = $this->seedCategories();

        foreach ($this->products() as $item) {
            $selling = (int) $item['selling_price'];
            $cost = (int) round($selling * $item['cost_ratio']);

            Product::query()->firstOrCreate(
                ['sku' => $item['sku']],
                [
                    'product_category_id' => $categories[$item['category']],
                    'name' => $item['name'],
                    'barcode' => $item['barcode'],
                    'unit' => $item['unit'],
                    'cost_price' => $cost,
                    'selling_price' => $selling,
                    'stock_quantity' => $item['stock'],
                    'minimum_stock' => $item['minimum_stock'],
                    'is_active' => true,
                ],
            );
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
                ['slug' => $slug],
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
     *     minimum_stock: int
     * }>
     */
    private function products(): array
    {
        return [
            // Makanan instan
            ['category' => 'MKN', 'name' => 'Indomie Goreng 85g', 'sku' => 'MKN-001', 'barcode' => '8996001301055', 'unit' => 'pcs', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 120, 'minimum_stock' => 24],
            ['category' => 'MKN', 'name' => 'Indomie Soto Mie 70g', 'sku' => 'MKN-002', 'barcode' => '8996001300010', 'unit' => 'pcs', 'selling_price' => 3500, 'cost_ratio' => 0.78, 'stock' => 96, 'minimum_stock' => 24],
            ['category' => 'MKN', 'name' => 'Mie Sedaap Goreng 90g', 'sku' => 'MKN-003', 'barcode' => '8998866100315', 'unit' => 'pcs', 'selling_price' => 3400, 'cost_ratio' => 0.78, 'stock' => 88, 'minimum_stock' => 24],
            ['category' => 'MKN', 'name' => 'Pop Mie Ayam 75g', 'sku' => 'MKN-004', 'barcode' => '8996001302519', 'unit' => 'pcs', 'selling_price' => 5500, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'MKN', 'name' => 'Sarimi Isi 2 Ayam Bawang', 'sku' => 'MKN-005', 'barcode' => '8998866101022', 'unit' => 'pcs', 'selling_price' => 4500, 'cost_ratio' => 0.77, 'stock' => 60, 'minimum_stock' => 12],

            // Minuman
            ['category' => 'MNM', 'name' => 'Aqua 600ml', 'sku' => 'MNM-001', 'barcode' => '8886008101053', 'unit' => 'pcs', 'selling_price' => 4000, 'cost_ratio' => 0.72, 'stock' => 144, 'minimum_stock' => 36],
            ['category' => 'MNM', 'name' => 'Le Minerale 600ml', 'sku' => 'MNM-002', 'barcode' => '8996007100264', 'unit' => 'pcs', 'selling_price' => 3500, 'cost_ratio' => 0.70, 'stock' => 120, 'minimum_stock' => 36],
            ['category' => 'MNM', 'name' => 'Teh Botol Sosro 450ml', 'sku' => 'MNM-003', 'barcode' => '8991002101054', 'unit' => 'pcs', 'selling_price' => 6000, 'cost_ratio' => 0.74, 'stock' => 64, 'minimum_stock' => 16],
            ['category' => 'MNM', 'name' => 'Ultra Milk Cokelat 250ml', 'sku' => 'MNM-004', 'barcode' => '8998009010015', 'unit' => 'pcs', 'selling_price' => 7000, 'cost_ratio' => 0.76, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Indomilk Kids Stroberi 115ml', 'sku' => 'MNM-005', 'barcode' => '8992753722013', 'unit' => 'pcs', 'selling_price' => 3500, 'cost_ratio' => 0.75, 'stock' => 56, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Pocari Sweat 500ml', 'sku' => 'MNM-006', 'barcode' => '8991002105014', 'unit' => 'pcs', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'MNM', 'name' => 'Fruit Tea Apple 350ml', 'sku' => 'MNM-007', 'barcode' => '8991002103508', 'unit' => 'pcs', 'selling_price' => 5500, 'cost_ratio' => 0.74, 'stock' => 52, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Coca-Cola Kaleng 320ml', 'sku' => 'MNM-008', 'barcode' => '8992761111014', 'unit' => 'pcs', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 60, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Sprite Kaleng 320ml', 'sku' => 'MNM-009', 'barcode' => '8992761112011', 'unit' => 'pcs', 'selling_price' => 8000, 'cost_ratio' => 0.73, 'stock' => 54, 'minimum_stock' => 12],
            ['category' => 'MNM', 'name' => 'Floridina Orange 350ml', 'sku' => 'MNM-010', 'barcode' => '8998866201012', 'unit' => 'pcs', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 18],
            ['category' => 'MNM', 'name' => 'Good Day Cappuccino 20g', 'sku' => 'MNM-011', 'barcode' => '8996001320010', 'unit' => 'pcs', 'selling_price' => 2000, 'cost_ratio' => 0.70, 'stock' => 100, 'minimum_stock' => 24],
            ['category' => 'MNM', 'name' => 'Kopi Kapal Api Special Mix 25g', 'sku' => 'MNM-012', 'barcode' => '8996001303011', 'unit' => 'pcs', 'selling_price' => 1500, 'cost_ratio' => 0.68, 'stock' => 150, 'minimum_stock' => 36],
            ['category' => 'MNM', 'name' => 'Torabika Creamy Latte 25g', 'sku' => 'MNM-013', 'barcode' => '8996001321017', 'unit' => 'pcs', 'selling_price' => 2500, 'cost_ratio' => 0.70, 'stock' => 90, 'minimum_stock' => 24],

            // Snack
            ['category' => 'SNK', 'name' => 'Chitato Sapi Panggang 68g', 'sku' => 'SNK-001', 'barcode' => '8998866400683', 'unit' => 'pcs', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 42, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Qtela Singkong Original 60g', 'sku' => 'SNK-002', 'barcode' => '8998866400607', 'unit' => 'pcs', 'selling_price' => 10000, 'cost_ratio' => 0.75, 'stock' => 38, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Taro Net Seaweed 32g', 'sku' => 'SNK-003', 'barcode' => '8998866400324', 'unit' => 'pcs', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 55, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Biskuat Cokelat 120g', 'sku' => 'SNK-004', 'barcode' => '8996001321201', 'unit' => 'pcs', 'selling_price' => 9000, 'cost_ratio' => 0.75, 'stock' => 44, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Roma Kelapa 300g', 'sku' => 'SNK-005', 'barcode' => '8996001323007', 'unit' => 'pcs', 'selling_price' => 14000, 'cost_ratio' => 0.76, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'SNK', 'name' => 'Better Sandwich Biscuit 112g', 'sku' => 'SNK-006', 'barcode' => '8996001321126', 'unit' => 'pcs', 'selling_price' => 8500, 'cost_ratio' => 0.75, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Nextar Brownies Soft 42g', 'sku' => 'SNK-007', 'barcode' => '8996001320420', 'unit' => 'pcs', 'selling_price' => 4500, 'cost_ratio' => 0.73, 'stock' => 66, 'minimum_stock' => 16],
            ['category' => 'SNK', 'name' => 'Good Time Cookies Choco Chip 72g', 'sku' => 'SNK-008', 'barcode' => '8996001320721', 'unit' => 'pcs', 'selling_price' => 8000, 'cost_ratio' => 0.75, 'stock' => 36, 'minimum_stock' => 10],
            ['category' => 'SNK', 'name' => 'Gery Saluut Malkist 110g', 'sku' => 'SNK-009', 'barcode' => '8996001321108', 'unit' => 'pcs', 'selling_price' => 7500, 'cost_ratio' => 0.74, 'stock' => 48, 'minimum_stock' => 12],
            ['category' => 'SNK', 'name' => 'Kacang Garuda Roasted 100g', 'sku' => 'SNK-010', 'barcode' => '8996001321009', 'unit' => 'pcs', 'selling_price' => 11000, 'cost_ratio' => 0.76, 'stock' => 28, 'minimum_stock' => 8],

            // Sembako
            ['category' => 'SMB', 'name' => 'Minyak Goreng Bimoli 1L', 'sku' => 'SMB-001', 'barcode' => '8999999001001', 'unit' => 'pcs', 'selling_price' => 22000, 'cost_ratio' => 0.88, 'stock' => 36, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Minyak Goreng Filma 2L', 'sku' => 'SMB-002', 'barcode' => '8999999002008', 'unit' => 'pcs', 'selling_price' => 42000, 'cost_ratio' => 0.88, 'stock' => 24, 'minimum_stock' => 6],
            ['category' => 'SMB', 'name' => 'Gula Pasir Gulaku 1kg', 'sku' => 'SMB-003', 'barcode' => '8999999003005', 'unit' => 'pcs', 'selling_price' => 17500, 'cost_ratio' => 0.90, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'SMB', 'name' => 'Beras Ramos Premium 5kg', 'sku' => 'SMB-004', 'barcode' => '8999999004002', 'unit' => 'pcs', 'selling_price' => 78000, 'cost_ratio' => 0.92, 'stock' => 18, 'minimum_stock' => 4],
            ['category' => 'SMB', 'name' => 'Tepung Terigu Segitiga Biru 1kg', 'sku' => 'SMB-005', 'barcode' => '8999999005009', 'unit' => 'pcs', 'selling_price' => 14000, 'cost_ratio' => 0.85, 'stock' => 32, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Mentega Blue Band 200g', 'sku' => 'SMB-006', 'barcode' => '8999999006006', 'unit' => 'pcs', 'selling_price' => 15000, 'cost_ratio' => 0.80, 'stock' => 26, 'minimum_stock' => 6],
            ['category' => 'SMB', 'name' => 'Susu Kental Manis Frisian Flag 370g', 'sku' => 'SMB-007', 'barcode' => '8999999007003', 'unit' => 'pcs', 'selling_price' => 14000, 'cost_ratio' => 0.82, 'stock' => 34, 'minimum_stock' => 8],
            ['category' => 'SMB', 'name' => 'Telur Ayam Negeri (tray 30 butir)', 'sku' => 'SMB-008', 'barcode' => '8999999008000', 'unit' => 'tray', 'selling_price' => 62000, 'cost_ratio' => 0.88, 'stock' => 12, 'minimum_stock' => 3],

            // Bumbu dapur
            ['category' => 'BMD', 'name' => 'Kecap Manis Bango 135ml', 'sku' => 'BMD-001', 'barcode' => '8999999010010', 'unit' => 'pcs', 'selling_price' => 10000, 'cost_ratio' => 0.78, 'stock' => 40, 'minimum_stock' => 10],
            ['category' => 'BMD', 'name' => 'Saus Sambal ABC 135ml', 'sku' => 'BMD-002', 'barcode' => '8999999010027', 'unit' => 'pcs', 'selling_price' => 8500, 'cost_ratio' => 0.76, 'stock' => 45, 'minimum_stock' => 10],
            ['category' => 'BMD', 'name' => 'Masako Ayam 9g (isi 10)', 'sku' => 'BMD-003', 'barcode' => '8999999010034', 'unit' => 'pcs', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Royco Ayam 9g (isi 10)', 'sku' => 'BMD-004', 'barcode' => '8999999010041', 'unit' => 'pcs', 'selling_price' => 7000, 'cost_ratio' => 0.74, 'stock' => 50, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Garam Dolpin 250g', 'sku' => 'BMD-005', 'barcode' => '8999999010058', 'unit' => 'pcs', 'selling_price' => 3000, 'cost_ratio' => 0.70, 'stock' => 60, 'minimum_stock' => 12],
            ['category' => 'BMD', 'name' => 'Saori Saus Tiram 135ml', 'sku' => 'BMD-006', 'barcode' => '8999999010065', 'unit' => 'pcs', 'selling_price' => 11000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6],

            // Perawatan diri
            ['category' => 'PRW', 'name' => 'Sabun Lifebuoy Total 10 85g', 'sku' => 'PRW-001', 'barcode' => '8999999020018', 'unit' => 'pcs', 'selling_price' => 4500, 'cost_ratio' => 0.72, 'stock' => 70, 'minimum_stock' => 16],
            ['category' => 'PRW', 'name' => 'Sampo Clear Men Cool Sport 70ml', 'sku' => 'PRW-002', 'barcode' => '8999999020025', 'unit' => 'pcs', 'selling_price' => 12000, 'cost_ratio' => 0.74, 'stock' => 30, 'minimum_stock' => 8],
            ['category' => 'PRW', 'name' => 'Pasta Gigi Pepsodent 75g', 'sku' => 'PRW-003', 'barcode' => '8999999020032', 'unit' => 'pcs', 'selling_price' => 8500, 'cost_ratio' => 0.73, 'stock' => 42, 'minimum_stock' => 10],
            ['category' => 'PRW', 'name' => 'Sabun Cuci Muka Biore 100g', 'sku' => 'PRW-004', 'barcode' => '8999999020049', 'unit' => 'pcs', 'selling_price' => 22000, 'cost_ratio' => 0.75, 'stock' => 20, 'minimum_stock' => 5],

            // Rumah tangga
            ['category' => 'RTG', 'name' => 'Deterjen Rinso Anti Noda 800g', 'sku' => 'RTG-001', 'barcode' => '8999999030015', 'unit' => 'pcs', 'selling_price' => 28000, 'cost_ratio' => 0.80, 'stock' => 22, 'minimum_stock' => 6],
            ['category' => 'RTG', 'name' => 'Pewangi Downy Mystique 900ml', 'sku' => 'RTG-002', 'barcode' => '8999999030022', 'unit' => 'pcs', 'selling_price' => 35000, 'cost_ratio' => 0.78, 'stock' => 16, 'minimum_stock' => 4],
            ['category' => 'RTG', 'name' => 'Tissue Paseo Soft 180 sheet', 'sku' => 'RTG-003', 'barcode' => '8999999030039', 'unit' => 'pcs', 'selling_price' => 12000, 'cost_ratio' => 0.76, 'stock' => 35, 'minimum_stock' => 8],
            ['category' => 'RTG', 'name' => 'Sabun Cuci Piring Sunlight 755ml', 'sku' => 'RTG-004', 'barcode' => '8999999030046', 'unit' => 'pcs', 'selling_price' => 18000, 'cost_ratio' => 0.77, 'stock' => 28, 'minimum_stock' => 6],
        ];
    }
}
