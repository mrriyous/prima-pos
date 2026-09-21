<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'username' => 'admin', 'role' => User::ROLE_ADMIN, 'password' => 'password'],
        );
        if ($user->role !== User::ROLE_ADMIN) {
            $user->forceFill(['role' => User::ROLE_ADMIN])->save();
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $categories = collect(['Makanan', 'Minuman', 'Kebutuhan rumah'])->mapWithKeys(function (string $name): array {
            $category = ProductCategory::query()->firstOrCreate(
                ['slug' => str($name)->slug()->toString()],
                ['name' => $name, 'is_active' => true],
            );

            return [$name => $category->id];
        });

        foreach ([
            ['Makanan', 'Indomie Goreng 85g', 'IDM-GR-85', '8996001301055', 3500, 80, 12],
            ['Makanan', 'Biskuit Kelapa 300g', 'BSK-KLP-300', '8991001122334', 12500, 34, 8],
            ['Minuman', 'Aqua 600ml', 'AQU-600', '8886008101053', 4500, 56, 12],
            ['Minuman', 'Teh Botol 450ml', 'THB-450', '8992752111012', 7000, 29, 8],
            ['Kebutuhan rumah', 'Minyak Goreng 1L', 'MYK-1L', '8993492100011', 18500, 24, 6],
            ['Kebutuhan rumah', 'Gula Pasir 1kg', 'GLK-1KG', '8997001010101', 17500, 8, 10],
        ] as [$category, $name, $sku, $barcode, $price, $stock, $minimum]) {
            Product::query()->firstOrCreate(['sku' => $sku], [
                'product_category_id' => $categories[$category],
                'name' => $name,
                'barcode' => $barcode,
                'unit' => 'pcs',
                'cost_price' => $price * 0.75,
                'selling_price' => $price,
                'stock_quantity' => $stock,
                'minimum_stock' => $minimum,
                'is_active' => true,
            ]);
        }
    }
}
