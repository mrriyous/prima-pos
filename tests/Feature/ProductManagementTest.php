<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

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
        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'product_category_id' => $drinks->id,
        ]);
        $this->actingAs($user)->post(route('products.store'), [
            ...$this->payload(),
            'name' => 'Air Mineral',
            'sku' => 'AIR-001',
            'units' => [[
                'name' => 'Pcs',
                'abbreviation' => 'pcs',
                'conversion_quantity' => 1,
                'price' => 3000,
                'barcode' => '8991001001',
                'is_base_unit' => true,
                'is_default_sale_unit' => true,
                'is_default_purchase_unit' => true,
            ]],
        ]);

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

    public function test_product_can_be_created_with_multiple_units_prices_and_barcodes(): void
    {
        $user = User::factory()->manager()->create();

        $this->actingAs($user)->post(route('products.store'), $this->payload())
            ->assertRedirect();

        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $this->actingAs($user)->get(route('products.edit', $product))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/Form')
                ->where('product.cost_price', 3500));
        $this->assertSame(3500.0, (float) $product->cost_price);
        $this->assertSame(0.0, (float) $product->average_cost_price);
        $this->assertSame(2, $product->units()->count());
        $this->assertDatabaseHas('product_units', ['product_id' => $product->id, 'name' => 'Dus', 'conversion_quantity' => 12]);
        $this->assertDatabaseHas('product_barcodes', ['product_id' => $product->id, 'barcode' => '8990000000012']);
        $this->assertDatabaseHas('product_prices', ['amount' => 54000]);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $product->id, 'quantity' => 0]);
    }

    public function test_product_configuration_can_be_updated_and_removed_units_are_archived(): void
    {
        $user = User::factory()->manager()->create();
        $this->actingAs($user)->post(route('products.store'), $this->payload());
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $units = $product->units()->orderBy('id')->get();
        $payload = $this->payload();
        $payload['name'] = 'Kopi Susu Premium';
        $payload['units'] = [[...$payload['units'][0], 'id' => $units[0]->id, 'price' => 6000, 'is_default_purchase_unit' => true]];

        $this->actingAs($user)->put(route('products.update', $product), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Kopi Susu Premium', 'selling_price' => 6000, 'cost_price' => 3500]);
        $this->assertSoftDeleted('product_units', ['id' => $units[1]->id]);
        $this->assertDatabaseHas('product_prices', ['product_unit_id' => $units[0]->id, 'amount' => 6000]);
    }

    public function test_archiving_product_removes_it_from_pos_without_removing_history_structures(): void
    {
        $user = User::factory()->manager()->create();
        $this->actingAs($user)->post(route('products.store'), $this->payload());
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();

        $this->actingAs($user)->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertSame(0, $product->units()->count());
        $this->assertSame(2, $product->units()->withTrashed()->count());
    }

    public function test_product_index_shows_catalog_fields_without_stock_or_cost(): void
    {
        $user = User::factory()->manager()->create();
        $this->actingAs($user)->post(route('products.store'), $this->payload());

        $this->actingAs($user)->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.sku', 'KOPI-001')
                ->where('products.data.0.sale_price_label', 'Rp 5.000 / Pcs')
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
                'units' => [[
                    'name' => 'Pcs', 'abbreviation' => 'pcs', 'conversion_quantity' => 1, 'price' => 1000,
                    'barcode' => "8997000000{$code}", 'is_base_unit' => true,
                    'is_default_sale_unit' => true, 'is_default_purchase_unit' => true,
                ]],
            ])->assertSessionHasNoErrors();
        }

        return Product::query()->where('sku', 'like', 'PRD-%')->orderBy('sku')->get();
    }

    public function test_barcodes_can_be_swapped_between_existing_units(): void
    {
        $user = User::factory()->manager()->create();
        $this->actingAs($user)->post(route('products.store'), $this->payload());
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $units = $product->units()->orderBy('id')->get();
        $payload = $this->payload();
        $payload['units'][0]['id'] = $units[0]->id;
        $payload['units'][1]['id'] = $units[1]->id;
        [$payload['units'][0]['barcode'], $payload['units'][1]['barcode']] = [$payload['units'][1]['barcode'], $payload['units'][0]['barcode']];

        $this->actingAs($user)->put(route('products.update', $product), $payload)
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('product_barcodes', ['product_unit_id' => $units[0]->id, 'barcode' => '8990000000012']);
        $this->assertDatabaseHas('product_barcodes', ['product_unit_id' => $units[1]->id, 'barcode' => '8990000000005']);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'name' => 'Kopi Susu', 'sku' => 'KOPI-001',
            'cost_price' => 3500,
            'minimum_stock' => 5, 'is_active' => true,
            'units' => [
                ['name' => 'Pcs', 'abbreviation' => 'pcs', 'conversion_quantity' => 1, 'price' => 5000, 'barcode' => '8990000000005', 'is_base_unit' => true, 'is_default_sale_unit' => true, 'is_default_purchase_unit' => false],
                ['name' => 'Dus', 'abbreviation' => 'dus', 'conversion_quantity' => 12, 'price' => 54000, 'barcode' => '8990000000012', 'is_base_unit' => false, 'is_default_sale_unit' => false, 'is_default_purchase_unit' => true],
            ],
        ];
    }
}
