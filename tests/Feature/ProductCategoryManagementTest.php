<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductCategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_manage_category_details_and_hierarchy(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->post(route('product-categories.store'), [
            'name' => 'Minuman',
            'code' => 'min',
            'description' => 'Semua produk minuman.',
        ])->assertRedirect(route('product-categories.index'));

        $parent = ProductCategory::query()->where('code', 'MIN')->firstOrFail();

        $this->actingAs($manager)->post(route('product-categories.store'), [
            'name' => 'Minuman Dingin',
            'code' => 'mnd',
            'parent_id' => $parent->id,
            'description' => 'Minuman yang disajikan dingin.',
        ])->assertRedirect(route('product-categories.index'));

        $child = ProductCategory::query()->where('code', 'MND')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);
        $this->assertSame('Minuman yang disajikan dingin.', $child->description);

        $this->actingAs($manager)->put(route('product-categories.update', $child), [
            'name' => 'Minuman Segar',
            'code' => 'SGR',
            'parent_id' => $parent->id,
            'description' => 'Pilihan minuman dingin dan segar.',
        ])->assertSessionHasNoErrors()->assertRedirect(route('product-categories.index'));

        $this->assertDatabaseHas('product_categories', [
            'id' => $child->id,
            'name' => 'Minuman Segar',
            'code' => 'SGR',
            'parent_id' => $parent->id,
            'description' => 'Pilihan minuman dingin dan segar.',
        ]);
    }

    public function test_category_index_is_searchable_and_exposes_management_data(): void
    {
        $manager = User::factory()->manager()->create();
        ProductCategory::query()->create([
            'name' => 'Makanan Ringan',
            'code' => 'SNK',
            'slug' => 'makanan-ringan',
            'description' => 'Camilan siap jual.',
            'is_active' => true,
        ]);

        $this->actingAs($manager)->get(route('product-categories.index', ['search' => 'SNK']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('product-categories/Index')
                ->where('categories.total', 1)
                ->where('categories.data.0.name', 'Makanan Ringan')
                ->where('categories.data.0.description', 'Camilan siap jual.')
                ->has('parentOptions', 1));
    }

    public function test_category_index_filters_by_parent_category(): void
    {
        $manager = User::factory()->manager()->create();
        $drinks = ProductCategory::query()->create([
            'name' => 'Minuman', 'code' => 'MIN', 'slug' => 'minuman', 'is_active' => true,
        ]);
        ProductCategory::query()->create([
            'name' => 'Makanan', 'code' => 'MKN', 'slug' => 'makanan', 'is_active' => true,
        ]);
        ProductCategory::query()->create([
            'parent_id' => $drinks->id,
            'name' => 'Minuman Dingin', 'code' => 'MND', 'slug' => 'minuman-dingin', 'is_active' => true,
        ]);

        $this->actingAs($manager)->get(route('product-categories.index', ['parent' => $drinks->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories.total', 1)
                ->where('categories.data.0.code', 'MND')
                ->where('filters.parent', (string) $drinks->id)
                ->has('parentFilterOptions', 1)
                ->where('parentFilterOptions.0.id', $drinks->id));

        $this->actingAs($manager)->get(route('product-categories.index', ['parent' => 'none']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('categories.total', 2)
                ->where('categories.data.0.code', 'MIN')
                ->where('categories.data.1.code', 'MKN'));

        $this->actingAs($manager)->get(route('product-categories.index', ['parent' => 'drop table']))
            ->assertSessionHasErrors('parent');
    }

    public function test_category_hierarchy_cannot_form_a_cycle(): void
    {
        $manager = User::factory()->manager()->create();
        $parent = ProductCategory::query()->create([
            'name' => 'Induk', 'code' => 'IND', 'slug' => 'induk', 'is_active' => true,
        ]);
        $child = ProductCategory::query()->create([
            'parent_id' => $parent->id,
            'name' => 'Anak', 'code' => 'ANK', 'slug' => 'anak', 'is_active' => true,
        ]);

        $this->actingAs($manager)->put(route('product-categories.update', $parent), [
            'name' => 'Induk',
            'code' => 'IND',
            'parent_id' => $child->id,
        ])->assertSessionHasErrors('parent_id');

        $this->assertNull($parent->fresh()->parent_id);
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        $manager = User::factory()->manager()->create();
        $category = ProductCategory::query()->create([
            'name' => 'Minuman', 'code' => 'MIN', 'slug' => 'minuman', 'is_active' => true,
        ]);
        Product::query()->create([
            'product_category_id' => $category->id,
            'name' => 'Air Mineral',
            'sku' => 'AIR-001',
            'unit' => 'pcs',
            'cost_price' => 0,
            'selling_price' => 5000,
            'stock_quantity' => 0,
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($manager)->delete(route('product-categories.destroy', $category))
            ->assertSessionHasErrors('category');

        $this->assertNotSoftDeleted($category);
    }
}
