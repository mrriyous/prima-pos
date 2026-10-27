<?php

namespace Tests\Feature;

use App\Http\Resources\Cashier\ProductResource as CashierProductResource;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_image_is_cropped_and_stored_in_reusable_webp_variants(): void
    {
        Storage::fake('public');
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'image' => UploadedFile::fake()->image('kopi.jpg', 1600, 1200),
            'image_crop' => ['left' => 300, 'top' => 100, 'width' => 800, 'height' => 800],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $directory = "product-images/{$product->business_id}/{$product->image_key}";

        foreach (['original', 'cropped', 'medium', 'thumb'] as $variant) {
            Storage::disk('public')->assertExists("{$directory}/{$variant}.webp");
        }

        $this->assertImageDimensions("{$directory}/original.webp", 1600, 1200);
        $this->assertImageDimensions("{$directory}/cropped.webp", 1200, 1200);
        $this->assertImageDimensions("{$directory}/medium.webp", 480, 480);
        $this->assertImageDimensions("{$directory}/thumb.webp", 128, 128);
        $this->assertStringContainsString("/storage/{$directory}/thumb.webp", $product->image_thumb_url);

        $unit = $product->units()->with(['product.inventoryBalances', 'prices', 'barcodes'])->firstOrFail();
        $cashierRequest = Request::create('http://10.0.2.2:8003/api/cashier/products/export');
        $cashierProduct = (new CashierProductResource($unit))->resolve($cashierRequest);
        $this->assertSame($product->image_key, $cashierProduct['image_key']);
        $this->assertSame("http://10.0.2.2:8003/storage/{$directory}/thumb.webp", $cashierProduct['image_url']);
        $this->assertSame($cashierProduct['image_url'], $cashierProduct['image_thumb_url']);
        $this->assertSame("http://10.0.2.2:8003/storage/{$directory}/medium.webp", $cashierProduct['image_medium_url']);
    }

    public function test_replacing_and_removing_product_image_cleans_up_superseded_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->manager()->create();
        $crop = ['left' => 0, 'top' => 0, 'width' => 800, 'height' => 800];

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'image' => UploadedFile::fake()->image('lama.jpg', 1000, 1000),
            'image_crop' => $crop,
        ])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $oldDirectory = "product-images/{$product->business_id}/{$product->image_key}";

        $this->actingAs($user)->post(route('products.update', $product), [
            ...$this->productInfo(),
            '_method' => 'put',
            'image' => UploadedFile::fake()->image('baru.png', 1200, 1200),
            'image_crop' => $crop,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $product->refresh();
        $newDirectory = "product-images/{$product->business_id}/{$product->image_key}";
        $this->assertFalse(Storage::disk('public')->directoryExists($oldDirectory));
        Storage::disk('public')->assertExists("{$newDirectory}/thumb.webp");

        $this->actingAs($user)->put(route('products.update', $product), [
            ...$this->productInfo(),
            'remove_image' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNull($product->fresh()->image_key);
        $this->assertFalse(Storage::disk('public')->directoryExists($newDirectory));
    }

    public function test_product_image_requires_valid_crop_coordinates(): void
    {
        Storage::fake('public');
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'image' => UploadedFile::fake()->image('kopi.jpg', 1000, 1000),
        ])->assertSessionHasErrors('image_crop');

        $this->assertDatabaseMissing('products', ['sku' => 'KOPI-001']);
    }

    public function test_manager_can_create_a_category_for_the_product_form(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->postJson(route('product-categories.store'), [
            'name' => 'Perawatan Tubuh',
            'code' => 'PRW',
        ])->assertCreated()
            ->assertJsonPath('category.name', 'Perawatan Tubuh')
            ->assertJsonPath('category.code', 'PRW');

        $this->assertDatabaseHas('product_categories', [
            'name' => 'Perawatan Tubuh',
            'code' => 'PRW',
            'slug' => 'perawatan-tubuh',
            'is_active' => true,
        ]);
    }

    public function test_category_creation_rejects_duplicate_names(): void
    {
        $user = User::factory()->manager()->create();
        ProductCategory::create([
            'name' => 'Minuman',
            'code' => 'MIN',
            'slug' => 'minuman',
            'is_active' => true,
        ]);

        $this->actingAs($user)->postJson(route('product-categories.store'), [
            'name' => 'Minuman',
            'code' => 'MNM',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertSame(1, ProductCategory::query()->count());
    }

    public function test_cashier_cannot_create_product_categories(): void
    {
        $cashier = User::factory()->create();

        $this->actingAs($cashier)->postJson(route('product-categories.store'), [
            'name' => 'Rahasia',
            'code' => 'RAH',
        ])->assertForbidden();
    }

    public function test_live_category_code_must_be_unique_but_archived_code_can_be_reused(): void
    {
        $user = User::factory()->manager()->create();
        $archived = ProductCategory::create([
            'name' => 'Lama',
            'code' => 'MIN',
            'slug' => 'lama',
            'is_active' => true,
        ]);
        $archived->delete();
        ProductCategory::create([
            'name' => 'Minuman',
            'code' => 'DRK',
            'slug' => 'minuman',
            'is_active' => true,
        ]);

        $this->actingAs($user)->postJson(route('product-categories.store'), [
            'name' => 'Snack',
            'code' => 'DRK',
        ])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->actingAs($user)->postJson(route('product-categories.store'), [
            'name' => 'Minuman Dingin',
            'code' => 'MIN',
        ])->assertCreated()->assertJsonPath('category.code', 'MIN');
    }

    public function test_product_index_searches_and_filters_and_shows_main_barcode_only(): void
    {
        $user = User::factory()->manager()->create();
        $drinks = ProductCategory::create([
            'name' => 'Minuman',
            'code' => 'MIN',
            'slug' => 'minuman',
            'is_active' => true,
        ]);
        $kopi = $this->createKopi($user);
        $kopi->update(['product_category_id' => $drinks->id]);
        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'name' => 'Air Mineral',
            'sku' => 'AIR-001',
            'price' => 3000, 'price_wholesale' => 3000,
            'barcode' => '8991001001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/Index')
                ->where('products.total', 2)
                ->where('products.data.0.barcode', '8991001001')
                ->where('products.data.1.barcode', '8990000000005')
                ->where('products.data.1.category_code', 'MIN')
                ->missing('products.data.1.units'));

        $this->actingAs($user)->get(route('products.index', ['search' => '8990000000012']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.total', 1)
                ->where('products.data.0.sku', 'KOPI-001')
                ->where('products.data.0.barcode', '8990000000005'));

        $this->actingAs($user)->get(route('products.index', ['category' => $drinks->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.sku', 'KOPI-001'));

        $this->actingAs($user)->get(route('products.index', ['category' => 'none']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('products.total', 1)->where('products.data.0.sku', 'AIR-001'));
    }

    public function test_product_is_created_with_its_base_unit_and_first_barcode(): void
    {
        $user = User::factory()->manager()->create();

        $response = $this->actingAs($user)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $response->assertRedirect(route('products.edit', [$product, 'tab' => 'units']));
        $unit = $product->units()->with(['barcodes', 'prices'])->sole();
        $this->assertSame('pcs', $product->unit);
        $this->assertSame(3500.0, (float) $product->cost_price);
        $this->assertSame(0.0, (float) $product->average_cost_price);
        $this->assertTrue($unit->is_base_unit && $unit->is_default_sale_unit && $unit->is_default_purchase_unit);
        $this->assertSame(5000.0, (float) $unit->prices->sole()->amount);
        $this->assertTrue($unit->barcodes->sole()->is_primary);
        $this->assertSame($product->business_id, $unit->barcodes->sole()->business_id);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $product->id, 'quantity' => 0]);

        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/Form')
                ->where('product.cost_price', 3500)
                ->where('product.base_unit', 'pcs')
                ->has('units', 1)
                ->where('units.0.conversion_label', '1 pcs')
                ->where('units.0.type_label', 'Satuan Dasar / Penjualan Utama / Pembelian Utama')
                ->where('units.0.price_label', 'Rp 5.000')
                ->has('barcodes', 1)
                ->where('barcodes.0.barcode', '8990000000005')
                ->where('barcodes.0.is_primary', true));
    }

    public function test_product_is_created_with_multiple_units_prices_and_barcodes_in_one_submission(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->productInfo(),
            'units' => [
                [
                    'name' => 'Piece', 'abbreviation' => 'PC', 'conversion_quantity' => 1,
                    'price' => 5000, 'price_wholesale' => 4500, 'barcode' => '8990000000005',
                    'is_default_sale_unit' => true, 'is_default_purchase_unit' => false,
                    'allows_decimal_quantity' => false,
                ],
                [
                    'name' => 'Dus', 'abbreviation' => 'DUS', 'conversion_quantity' => 12,
                    'price' => 54000, 'price_wholesale' => 50000, 'barcode' => '8990000000012',
                    'is_default_sale_unit' => false, 'is_default_purchase_unit' => true,
                    'allows_decimal_quantity' => false,
                ],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $units = $product->units()->with(['prices', 'barcodes'])->orderBy('id')->get();

        $this->assertCount(2, $units);
        $this->assertTrue($units[0]->is_base_unit);
        $this->assertTrue($units[0]->is_default_sale_unit);
        $this->assertFalse($units[0]->is_default_purchase_unit);
        $this->assertSame(5000.0, (float) $units[0]->prices->sole()->amount);
        $this->assertSame(4500.0, (float) $units[0]->prices->sole()->amount_wholesale);
        $this->assertSame('8990000000005', $units[0]->barcodes->sole()->barcode);

        $this->assertFalse($units[1]->is_base_unit);
        $this->assertTrue($units[1]->is_default_purchase_unit);
        $this->assertSame(12.0, (float) $units[1]->conversion_quantity);
        $this->assertSame(54000.0, (float) $units[1]->prices->sole()->amount);
        $this->assertSame(50000.0, (float) $units[1]->prices->sole()->amount_wholesale);
        $this->assertSame('8990000000012', $units[1]->barcodes->sole()->barcode);
    }

    public function test_multi_unit_product_rejects_duplicate_unit_data_without_creating_partial_records(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->productInfo(),
            'units' => [
                [
                    'name' => 'Piece', 'abbreviation' => 'PC', 'conversion_quantity' => 1,
                    'price' => 5000, 'price_wholesale' => 4500, 'barcode' => '8990000000005',
                    'is_default_sale_unit' => true, 'is_default_purchase_unit' => true,
                    'allows_decimal_quantity' => false,
                ],
                [
                    'name' => 'piece', 'abbreviation' => 'pc', 'conversion_quantity' => 12,
                    'price' => 54000, 'price_wholesale' => 50000, 'barcode' => '8990000000005',
                    'is_default_sale_unit' => false, 'is_default_purchase_unit' => false,
                    'allows_decimal_quantity' => false,
                ],
            ],
        ])->assertSessionHasErrors([
            'units.1.name',
            'units.1.abbreviation',
            'units.1.barcode',
        ]);

        $this->assertDatabaseMissing('products', ['sku' => 'KOPI-001']);
        $this->assertSame(0, ProductUnit::withTrashed()->count());
        $this->assertSame(0, ProductPrice::withTrashed()->count());
        $this->assertSame(0, ProductBarcode::withTrashed()->count());
    }

    public function test_saving_product_info_leaves_units_prices_and_barcodes_untouched(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $rows = $this->catalogRowCounts();

        $this->actingAs($user)->put(route('products.update', $product), [
            ...$this->productInfo(),
            'name' => 'Kopi Susu Premium',
            'cost_price' => 4000,
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.edit', $product));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Kopi Susu Premium', 'cost_price' => 4000]);
        $this->assertSame($rows, $this->catalogRowCounts());
    }

    public function test_product_sku_is_normalized_to_uppercase_on_the_server(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'sku' => ' kopi-001 ',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['sku' => 'KOPI-001']);
    }

    public function test_product_minimum_stock_preserves_four_decimal_places(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'minimum_stock' => 1.2345,
        ])->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $this->assertSame(1.2345, (float) $product->minimum_stock);

        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertInertia(fn (Assert $page) => $page->where('product.minimum_stock', 1.2345));
    }

    public function test_unit_can_be_added_and_take_over_a_default_role(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);

        $this->actingAs($user)->post(route('products.units.store', $product), [
            'name' => 'Renceng', 'abbreviation' => 'rcg', 'conversion_quantity' => 6, 'price' => 28000, 'price_wholesale' => 28000,
            'is_default_sale_unit' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.edit', [$product, 'tab' => 'units']));

        $this->assertSame(['rcg'], $product->units()->where('is_default_sale_unit', true)->pluck('abbreviation')->all());
        $this->assertSame(['dus'], $product->units()->where('is_default_purchase_unit', true)->pluck('abbreviation')->all());

        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertInertia(fn (Assert $page) => $page
                ->has('units', 3)
                ->where('units.1.name', 'Renceng')
                ->where('units.1.conversion_label', '6 pcs')
                ->where('units.1.price_label', 'Rp 28.000')
                ->where('units.1.is_default_sale_unit', true)
                ->where('units.2.name', 'Dus'));
    }

    public function test_unit_name_and_abbreviation_must_be_unique_within_the_product(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);

        $this->actingAs($user)->post(route('products.units.store', $product), [
            'name' => 'dus', 'abbreviation' => 'DUS', 'conversion_quantity' => 24, 'price' => 100000, 'price_wholesale' => 100000,
        ])->assertSessionHasErrors(['name', 'abbreviation']);

        $this->assertSame(2, $product->units()->count());
    }

    public function test_new_unit_can_be_saved_with_its_first_barcode(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);

        $this->actingAs($user)->post(route('products.units.store', $product), [
            'name' => 'Renceng', 'abbreviation' => 'rcg', 'conversion_quantity' => 6, 'price' => 28000, 'price_wholesale' => 28000,
            'barcode' => ' 8990000000029 ',
        ])->assertSessionHasNoErrors();

        $renceng = $product->units()->where('abbreviation', 'rcg')->sole();
        $barcode = $renceng->barcodes()->sole();
        $this->assertSame('8990000000029', $barcode->barcode);
        $this->assertTrue($barcode->is_primary);
        $this->assertSame($product->business_id, $barcode->business_id);

        $this->actingAs($user)->post(route('products.units.store', $product), [
            'name' => 'Pak', 'abbreviation' => 'pak', 'conversion_quantity' => 12, 'price' => 55000, 'price_wholesale' => 55000,
            'barcode' => '8990000000005',
        ])->assertSessionHasErrors('barcode');
        $this->assertSame(3, $product->units()->count());

        $this->actingAs($user)->put(route('products.units.update', [$product, $renceng]), [
            'name' => 'Renceng', 'abbreviation' => 'rcg', 'conversion_quantity' => 6, 'price' => 28000, 'price_wholesale' => 28000,
            'barcode' => '8990000000036',
        ])->assertSessionHasErrors('barcode');
        $this->assertSame(1, $renceng->barcodes()->count());
    }

    public function test_price_change_keeps_history_and_unchanged_price_adds_no_row(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();
        $unit = ['name' => 'Pcs', 'abbreviation' => 'pcs'];

        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [...$unit, 'price' => 6000, 'price_wholesale' => 6000])
            ->assertSessionHasNoErrors();
        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [...$unit, 'price' => 6000, 'price_wholesale' => 6000])
            ->assertSessionHasNoErrors();

        $prices = ProductPrice::query()->where('product_unit_id', $base->id)->orderBy('id')->get();
        $this->assertCount(2, $prices);
        $this->assertFalse($prices[0]->is_active);
        $this->assertNotNull($prices[0]->ends_at);
        $this->assertTrue($prices[1]->is_active);
        $this->assertSame(6000.0, (float) $base->fresh()->activeRetailPrice()?->amount);
    }

    public function test_product_can_be_created_with_a_base_unit_sold_by_weight(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'sku' => 'BRS-001', 'unit_name' => 'Kilogram', 'unit_abbreviation' => 'kg', 'barcode' => null, 'allows_decimal_quantity' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();

        $rice = Product::query()->where('sku', 'BRS-001')->firstOrFail()->units()->sole();
        $this->assertTrue($rice->allows_decimal_quantity);
        $this->assertTrue($rice->is_base_unit);
        $this->assertFalse(Product::query()->where('sku', 'KOPI-001')->firstOrFail()->units()->sole()->allows_decimal_quantity);
    }

    public function test_unit_can_be_marked_as_sold_by_weight(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();
        $unit = ['name' => 'Pcs', 'abbreviation' => 'pcs', 'price' => 5000, 'price_wholesale' => 5000];

        $this->assertFalse($base->allows_decimal_quantity);

        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [...$unit, 'allows_decimal_quantity' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($base->fresh()->allows_decimal_quantity);

        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertInertia(fn (Assert $page) => $page->where('units.0.allows_decimal_quantity', true));

        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [...$unit, 'allows_decimal_quantity' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($base->fresh()->allows_decimal_quantity);
    }

    public function test_renaming_the_base_unit_updates_the_product_base_unit_label(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [
            'name' => 'Piece', 'abbreviation' => 'PC', 'conversion_quantity' => 5, 'price' => 5000, 'price_wholesale' => 5000,
        ])->assertSessionHasNoErrors();

        $this->assertSame('PC', $product->fresh()->unit);
        $this->assertSame(1.0, (float) $base->fresh()->conversion_quantity);
    }

    public function test_conversion_is_locked_once_the_unit_has_stock_history(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $carton = $product->units()->where('abbreviation', 'dus')->firstOrFail();
        DB::table('inventory_transaction_lines')->insert([
            'inventory_transaction_id' => 1, 'product_id' => $product->id, 'product_unit_id' => $carton->id,
            'quantity' => 1, 'base_quantity' => 12, 'unit_cost' => 42000, 'total_cost' => 42000,
            'balance_quantity_after' => 12, 'average_cost_after' => 3500, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->put(route('products.units.update', [$product, $carton]), [
            'name' => 'Dus', 'abbreviation' => 'dus', 'conversion_quantity' => 24, 'price' => 54000, 'price_wholesale' => 54000,
        ])->assertSessionHasErrors('conversion_quantity');
        $this->assertSame(12.0, (float) $carton->fresh()->conversion_quantity);

        $this->actingAs($user)->put(route('products.units.update', [$product, $carton]), [
            'name' => 'Karton', 'abbreviation' => 'ktn', 'conversion_quantity' => 12, 'price' => 55000, 'price_wholesale' => 55000,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Karton', $carton->fresh()->name);

        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.0.conversion_locked', false)
                ->where('units.1.conversion_locked', true));
    }

    public function test_base_and_default_units_cannot_be_deleted_until_roles_move(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();
        $carton = $product->units()->where('abbreviation', 'dus')->firstOrFail();

        $this->actingAs($user)->delete(route('products.units.destroy', [$product, $base]))->assertSessionHasErrors('unit');
        $this->actingAs($user)->delete(route('products.units.destroy', [$product, $carton]))->assertSessionHasErrors('unit');

        $this->actingAs($user)->put(route('products.units.update', [$product, $base]), [
            'name' => 'Pcs', 'abbreviation' => 'pcs', 'price' => 5000, 'price_wholesale' => 5000, 'is_default_purchase_unit' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->delete(route('products.units.destroy', [$product, $carton]))->assertSessionHasNoErrors();

        $this->assertSoftDeleted('product_units', ['id' => $carton->id]);
        $this->assertSoftDeleted('product_barcodes', ['barcode' => '8990000000012']);
    }

    public function test_a_unit_can_have_several_barcodes_with_one_primary(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();

        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000098', 'product_unit_id' => $base->id, 'label' => 'Kemasan lama',
        ])->assertSessionHasNoErrors();
        $old = ProductBarcode::query()->where('barcode', '8990000000005')->firstOrFail();
        $added = ProductBarcode::query()->where('barcode', '8990000000098')->firstOrFail();
        $this->assertTrue($old->is_primary);
        $this->assertFalse($added->is_primary);
        $this->assertSame('Kemasan lama', $added->label);

        $this->actingAs($user)->put(route('products.barcodes.update', [$product, $added]), [
            'product_unit_id' => $base->id, 'label' => 'Kemasan lama', 'is_primary' => true,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($old->fresh()->is_primary);
        $this->assertTrue($added->fresh()->is_primary);

        $cashier = (new CashierProductResource($base->fresh()->load(['product.inventoryBalances', 'prices', 'barcodes'])))
            ->resolve(Request::create('/api/cashier/products/export'));
        $this->assertSame('8990000000098', $cashier['barcode']);

        $this->actingAs($user)->delete(route('products.barcodes.destroy', [$product, $added]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('product_barcodes', ['id' => $added->id]);
        $this->assertTrue($old->fresh()->is_primary);
    }

    public function test_moving_a_barcode_keeps_one_primary_on_both_units(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();
        $carton = $product->units()->where('abbreviation', 'dus')->firstOrFail();
        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000098', 'product_unit_id' => $base->id,
        ])->assertSessionHasNoErrors();
        $primary = ProductBarcode::query()->where('barcode', '8990000000005')->firstOrFail();

        $this->actingAs($user)->put(route('products.barcodes.update', [$product, $primary]), [
            'product_unit_id' => $carton->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($carton->id, $primary->fresh()->product_unit_id);
        $this->assertFalse($primary->fresh()->is_primary);
        $this->assertSame(['8990000000012'], $carton->barcodes()->where('is_primary', true)->pluck('barcode')->all());
        $this->assertSame(['8990000000098'], $base->barcodes()->where('is_primary', true)->pluck('barcode')->all());
    }

    public function test_barcode_value_cannot_be_edited_after_saving(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $barcode = ProductBarcode::query()->where('barcode', '8990000000005')->firstOrFail();

        $this->actingAs($user)->put(route('products.barcodes.update', [$product, $barcode]), [
            'barcode' => '1111', 'product_unit_id' => $barcode->product_unit_id,
        ])->assertSessionHasErrors('barcode');

        $this->assertSame('8990000000005', $barcode->fresh()->barcode);
    }

    public function test_barcode_is_unique_within_the_business_only(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $base = $product->units()->where('is_base_unit', true)->firstOrFail();
        DB::table('product_barcodes')->insert([
            'business_id' => $user->business_id + 1000, 'product_id' => 999999, 'product_unit_id' => 999999,
            'barcode' => '8992388101010', 'barcode_type' => 'ean', 'is_primary' => true, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(), 'name' => 'Indomie', 'sku' => 'IDM-001', 'barcode' => '8992388101010',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8992388101010', 'product_unit_id' => $base->id,
        ])->assertSessionHasErrors(['barcode' => 'Barcode ini sudah dipakai oleh produk Indomie.']);

        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => 'IDM-001', 'product_unit_id' => $base->id,
        ])->assertSessionHasErrors(['barcode' => 'Barcode ini sudah dipakai oleh produk Indomie.']);

        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000005', 'product_unit_id' => $base->id,
        ])->assertSessionHasErrors(['barcode' => 'Barcode ini sudah terdaftar di produk ini.']);
    }

    public function test_deleted_products_release_their_sku_and_barcodes(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);

        $this->actingAs($user)->post(route('products.store'), [...$this->payload(), 'barcode' => null])
            ->assertSessionHasErrors('sku');

        $this->actingAs($user)->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertSame(0, $product->units()->count());
        $this->assertSame(2, $product->units()->withTrashed()->count());
        $this->assertSame(0, ProductBarcode::query()->where('product_id', $product->id)->count());

        $this->actingAs($user)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, Product::query()->where('sku', 'KOPI-001')->count());
    }

    public function test_sku_cannot_equal_another_products_barcode(): void
    {
        $user = User::factory()->manager()->create();
        $this->createKopi($user);

        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(), 'sku' => '8990000000012', 'barcode' => null,
        ])->assertSessionHasErrors(['sku' => 'SKU ini sudah dipakai sebagai barcode produk Kopi Susu.']);
    }

    public function test_category_from_another_business_is_rejected(): void
    {
        $user = User::factory()->manager()->create();
        $foreignId = DB::table('product_categories')->insertGetId([
            'business_id' => $user->business_id + 1000, 'name' => 'Asing', 'code' => 'ASG', 'slug' => 'asing',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->post(route('products.store'), [...$this->payload(), 'product_category_id' => $foreignId])
            ->assertSessionHasErrors('product_category_id');
    }

    public function test_units_and_barcodes_of_another_product_are_not_reachable(): void
    {
        $user = User::factory()->manager()->create();
        $product = $this->createKopi($user);
        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(), 'name' => 'Teh', 'sku' => 'TEH-001', 'barcode' => '8990000000111',
        ])->assertSessionHasNoErrors();
        $other = Product::query()->where('sku', 'TEH-001')->firstOrFail();
        $foreignUnit = $other->units()->firstOrFail();
        $foreignBarcode = ProductBarcode::query()->where('barcode', '8990000000111')->firstOrFail();

        $this->actingAs($user)->delete(route('products.units.destroy', [$product, $foreignUnit]))->assertNotFound();
        $this->actingAs($user)->delete(route('products.barcodes.destroy', [$product, $foreignBarcode]))->assertNotFound();
        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000222', 'product_unit_id' => $foreignUnit->id,
        ])->assertSessionHasErrors('product_unit_id');
    }

    public function test_cashier_cannot_manage_units_or_barcodes(): void
    {
        $product = $this->createKopi(User::factory()->manager()->create());
        $cashier = User::factory()->create();

        $this->actingAs($cashier)->post(route('products.units.store', $product), [
            'name' => 'Pak', 'abbreviation' => 'pak', 'conversion_quantity' => 5, 'price' => 1, 'price_wholesale' => 1,
        ])->assertForbidden();
        $this->actingAs($cashier)->post(route('products.barcodes.store', $product), [
            'barcode' => '123', 'product_unit_id' => $product->units()->value('id'),
        ])->assertForbidden();
    }

    public function test_product_index_shows_catalog_fields_without_stock_or_cost(): void
    {
        $user = User::factory()->manager()->create();
        $this->actingAs($user)->post(route('products.store'), [...$this->payload(), 'unit_name' => 'Pcs', 'price_wholesale' => 4500]);

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.sku', 'KOPI-001')
                ->where('products.data.0.sale_price_label', 'Rp 5.000 / Pcs')
                ->where('products.data.0.wholesale_price_label', 'Rp 4.500 / Pcs')
                ->where('products.data.0.category_display', 'Tanpa kategori')
                ->missing('products.data.0.stock_label')
                ->missing('products.data.0.average_cost_formatted')
                ->missing('products.data.0.stock_value_formatted'));
    }

    public function test_product_list_can_be_filtered_by_status(): void
    {
        $user = User::factory()->manager()->create();
        [$active, $inactive] = $this->createProducts($user, 2);
        $inactive->update(['is_active' => false]);

        $this->actingAs($user)->get(route('products.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'inactive')
                ->has('statusOptions', 3)
                ->has('products.data', 1)
                ->where('products.data.0.id', $inactive->id));

        $this->actingAs($user)->get(route('products.index', ['status' => 'active']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.id', $active->id));

        $this->actingAs($user)->get(route('products.index', ['status' => 'archived']))
            ->assertSessionHasErrors('status');
    }

    public function test_products_can_be_deactivated_and_activated_in_bulk(): void
    {
        $user = User::factory()->manager()->create();
        [$first, $second] = $this->createProducts($user, 2);

        $this->actingAs($user)->patch(route('products.bulk-status'), [
            'product_ids' => [$first->id, $second->id],
            'is_active' => false,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('products', ['id' => $first->id, 'is_active' => false]);
        $this->assertDatabaseHas('products', ['id' => $second->id, 'is_active' => false]);

        $this->actingAs($user)->patch(route('products.bulk-status'), [
            'product_ids' => [$first->id],
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $first->id, 'is_active' => true]);
        $this->assertDatabaseHas('products', ['id' => $second->id, 'is_active' => false]);
    }

    public function test_bulk_delete_removes_only_the_selected_products(): void
    {
        $user = User::factory()->manager()->create();
        [$first, $second, $kept] = $this->createProducts($user, 3);

        $this->actingAs($user)->delete(route('products.bulk-destroy'), [
            'product_ids' => [$first->id, $second->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSoftDeleted('products', ['id' => $first->id]);
        $this->assertSoftDeleted('products', ['id' => $second->id]);
        $this->assertSame(0, $first->units()->count());
        $this->assertNotSoftDeleted('products', ['id' => $kept->id]);
    }

    public function test_bulk_actions_reject_products_outside_the_business_and_cashiers(): void
    {
        $user = User::factory()->manager()->create();
        [$own, $foreign] = $this->createProducts($user, 2);
        DB::table('products')->where('id', $foreign->id)->update(['business_id' => $user->business_id + 1000]);

        $this->actingAs($user)->delete(route('products.bulk-destroy'), [
            'product_ids' => [$own->id, $foreign->id],
        ])->assertSessionHasErrors('product_ids.1');
        $this->assertNotSoftDeleted('products', ['id' => $own->id]);

        $this->actingAs(User::factory()->create())->patch(route('products.bulk-status'), [
            'product_ids' => [$own->id],
            'is_active' => false,
        ])->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $own->id, 'is_active' => true]);
    }

    public function test_emptied_last_page_redirects_to_the_new_last_page(): void
    {
        $user = User::factory()->manager()->create();
        $products = $this->createProducts($user, 16);
        $products->last()->delete();

        $this->actingAs($user)->get(route('products.index', ['page' => 2]))
            ->assertRedirect(route('products.index', ['page' => 1]));
    }

    /** @return Collection<int, Product> */
    private function createProducts(User $user, int $count): Collection
    {
        foreach (range(1, $count) as $number) {
            $code = str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $this->actingAs($user)->post(route('products.store'), [
                ...$this->payload(),
                'name' => "Produk {$code}",
                'sku' => "PRD-{$code}",
                'price' => 1000, 'price_wholesale' => 1000,
                'barcode' => "8997000000{$code}",
            ])->assertSessionHasNoErrors();
        }

        return Product::query()->where('sku', 'like', 'PRD-%')->orderBy('sku')->get();
    }

    /** Kopi Susu sold per pcs and bought per dus of 12, each with its own barcode. */
    private function createKopi(User $user): Product
    {
        $this->actingAs($user)->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $this->actingAs($user)->post(route('products.units.store', $product), [
            'name' => 'Dus', 'abbreviation' => 'dus', 'conversion_quantity' => 12, 'price' => 54000, 'price_wholesale' => 54000,
            'is_default_purchase_unit' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('products.barcodes.store', $product), [
            'barcode' => '8990000000012', 'product_unit_id' => $product->units()->where('abbreviation', 'dus')->value('id'),
        ])->assertSessionHasNoErrors();

        return $product;
    }

    /** @return array<string, mixed> */
    private function productInfo(): array
    {
        return ['name' => 'Kopi Susu', 'sku' => 'KOPI-001', 'cost_price' => 3500, 'minimum_stock' => 5, 'is_active' => true];
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            ...$this->productInfo(),
            'unit_name' => 'Pcs', 'unit_abbreviation' => 'pcs', 'price' => 5000, 'price_wholesale' => 5000, 'barcode' => '8990000000005',
        ];
    }

    /** @return list<int> */
    private function catalogRowCounts(): array
    {
        return [
            ProductUnit::withTrashed()->count(),
            ProductPrice::withTrashed()->count(),
            ProductBarcode::withTrashed()->count(),
        ];
    }

    private function assertImageDimensions(string $path, int $width, int $height): void
    {
        $dimensions = getimagesize(Storage::disk('public')->path($path));

        $this->assertIsArray($dimensions);
        $this->assertSame($width, $dimensions[0]);
        $this->assertSame($height, $dimensions[1]);
    }
}
